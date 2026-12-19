
<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    public function up(): void
    {
        DB::unprepared(<<<'SQL'
        DO $$
        DECLARE
            v_events_oid OID;
            v_memberships_oid OID;
            v_validator_oid OID;
            v_app_oid OID;

            v_record_function_oid OID;
            v_mutation_function_oid OID;
            v_context_function_oid OID;

            v_policy_count INTEGER;
            v_trigger_count INTEGER;
            v_public_execute BOOLEAN;
            v_app_execute BOOLEAN;
            v_policy_expression TEXT;
            v_policy_roles OID[];
            v_function_config TEXT[];
            v_index_oid OID;
        BEGIN
            /*
             * 1. Validate required database roles.
             */
            SELECT oid
            INTO v_validator_oid
            FROM pg_catalog.pg_roles
            WHERE rolname = 'aprm_rls_validator'
              AND rolcanlogin = FALSE
              AND rolsuper = FALSE
              AND rolbypassrls = TRUE;

            IF v_validator_oid IS NULL THEN
                RAISE EXCEPTION
                    'Invalid aprm_rls_validator role configuration.';
            END IF;

            SELECT oid
            INTO v_app_oid
            FROM pg_catalog.pg_roles
            WHERE rolname = 'risk_raymand'
              AND rolcanlogin = TRUE
              AND rolsuper = FALSE
              AND rolbypassrls = FALSE;

            IF v_app_oid IS NULL THEN
                RAISE EXCEPTION
                    'Invalid risk_raymand role configuration.';
            END IF;

            IF pg_catalog.pg_has_role(
                'risk_raymand',
                'aprm_rls_validator',
                'MEMBER'
            ) THEN
                RAISE EXCEPTION
                    'risk_raymand must not inherit validator privileges.';
            END IF;

            /*
             * 2. Validate required tables.
             */
            v_events_oid := pg_catalog.to_regclass(
                'public.tenant_membership_events'
            );

            v_memberships_oid := pg_catalog.to_regclass(
                'public.tenant_user_memberships'
            );

            IF v_events_oid IS NULL
               OR v_memberships_oid IS NULL THEN
                RAISE EXCEPTION
                    'Required membership event or membership table is missing.';
            END IF;

            IF NOT EXISTS (
                SELECT 1
                FROM pg_catalog.pg_class
                WHERE oid = v_events_oid
                  AND relrowsecurity = TRUE
                  AND relforcerowsecurity = TRUE
            ) THEN
                RAISE EXCEPTION
                    'Membership event table must enforce RLS.';
            END IF;

            /*
             * 3. Validate required event columns.
             */
            IF NOT EXISTS (
                SELECT 1
                FROM information_schema.columns
                WHERE table_schema = 'public'
                  AND table_name = 'tenant_membership_events'
                  AND column_name = 'tenant_id'
            ) OR NOT EXISTS (
                SELECT 1
                FROM information_schema.columns
                WHERE table_schema = 'public'
                  AND table_name = 'tenant_membership_events'
                  AND column_name = 'membership_id'
            ) OR NOT EXISTS (
                SELECT 1
                FROM information_schema.columns
                WHERE table_schema = 'public'
                  AND table_name = 'tenant_membership_events'
                  AND column_name = 'actor_user_id'
            ) OR NOT EXISTS (
                SELECT 1
                FROM information_schema.columns
                WHERE table_schema = 'public'
                  AND table_name = 'tenant_membership_events'
                  AND column_name = 'event_type'
            ) OR NOT EXISTS (
                SELECT 1
                FROM information_schema.columns
                WHERE table_schema = 'public'
                  AND table_name = 'tenant_membership_events'
                  AND column_name = 'created_at'
            ) OR NOT EXISTS (
                SELECT 1
                FROM information_schema.columns
                WHERE table_schema = 'public'
                  AND table_name = 'tenant_membership_events'
                  AND column_name = 'correlation_id'
            ) THEN
                RAISE EXCEPTION
                    'One or more required audit event columns are missing.';
            END IF;

            /*
             * 4. Resolve required functions.
             */
            v_record_function_oid := pg_catalog.to_regprocedure(
                'public.aprm_record_membership_event()'
            );

            v_mutation_function_oid := pg_catalog.to_regprocedure(
                'public.aprm_prevent_membership_event_mutation()'
            );

            v_context_function_oid := pg_catalog.to_regprocedure(
                'public.aprm_membership_event_context_valid()'
            );

            IF v_record_function_oid IS NULL
               OR v_mutation_function_oid IS NULL
               OR v_context_function_oid IS NULL THEN
                RAISE EXCEPTION
                    'One or more required membership event functions are missing.';
            END IF;

            /*
             * 5. Validate membership recording trigger.
             */
            SELECT COUNT(*)
            INTO v_trigger_count
            FROM pg_catalog.pg_trigger
            WHERE tgrelid = v_memberships_oid
              AND tgname = 'trg_aprm_record_membership_event'
              AND NOT tgisinternal
              AND tgenabled <> 'D'
              AND tgfoid = v_record_function_oid;

            IF v_trigger_count <> 1 THEN
                RAISE EXCEPTION
                    'Membership event recording trigger is missing, disabled, duplicated, or incorrectly bound.';
            END IF;

            /*
             * 6. Validate append-only trigger.
             */
            SELECT COUNT(*)
            INTO v_trigger_count
            FROM pg_catalog.pg_trigger
            WHERE tgrelid = v_events_oid
              AND tgname =
                  'trg_aprm_prevent_membership_event_mutation'
              AND NOT tgisinternal
              AND tgenabled <> 'D'
              AND tgfoid = v_mutation_function_oid;

            IF v_trigger_count <> 1 THEN
                RAISE EXCEPTION
                    'Append-only event trigger is missing, disabled, duplicated, or incorrectly bound.';
            END IF;

            /*
             * 7. Validate function security properties.
             */
            IF NOT EXISTS (
                SELECT 1
                FROM pg_catalog.pg_proc
                WHERE oid = v_record_function_oid
                  AND prosecdef = TRUE
                  AND proowner = v_validator_oid
                  AND proconfig @>
                      ARRAY['search_path=pg_catalog, pg_temp']
            ) THEN
                RAISE EXCEPTION
                    'Membership event recording function is insecure.';
            END IF;

            IF NOT EXISTS (
                SELECT 1
                FROM pg_catalog.pg_proc
                WHERE oid = v_mutation_function_oid
                  AND prosecdef = TRUE
                  AND proowner = v_validator_oid
                  AND proconfig @>
                      ARRAY['search_path=pg_catalog, pg_temp']
            ) THEN
                RAISE EXCEPTION
                    'Membership event immutability function is insecure.';
            END IF;

            IF NOT EXISTS (
                SELECT 1
                FROM pg_catalog.pg_proc
                WHERE oid = v_context_function_oid
                  AND prosecdef = TRUE
                  AND proowner = v_validator_oid
                  AND provolatile = 'v'
                  AND proconfig @>
                      ARRAY['search_path=pg_catalog, pg_temp']
                  AND proconfig @>
                      ARRAY['row_security=on']
            ) THEN
                RAISE EXCEPTION
                    'Membership event context function is insecure or not VOLATILE.';
            END IF;

            /*
             * 8. Validate context function execution privileges.
             */
            SELECT
                pg_catalog.has_function_privilege(
                    'risk_raymand',
                    v_context_function_oid,
                    'EXECUTE'
                )
            INTO v_app_execute;

            IF NOT v_app_execute THEN
                RAISE EXCEPTION
                    'Application role cannot execute membership event context function.';
            END IF;

            SELECT EXISTS (
                SELECT 1
                FROM pg_catalog.aclexplode(
                    COALESCE(
                        (
                            SELECT proacl
                            FROM pg_catalog.pg_proc
                            WHERE oid = v_context_function_oid
                        ),
                        pg_catalog.acldefault(
                            'f',
                            v_validator_oid
                        )
                    )
                ) AS acl
                WHERE acl.grantee = 0
                  AND acl.privilege_type = 'EXECUTE'
            )
            INTO v_public_execute;

            IF v_public_execute THEN
                RAISE EXCEPTION
                    'PUBLIC must not have EXECUTE privilege on context function.';
            END IF;

            /*
             * 9. Validate trigger function execution privileges.
             *
             * Application execution is not required for trigger invocation.
             */
            IF pg_catalog.has_function_privilege(
                'risk_raymand',
                v_record_function_oid,
                'EXECUTE'
            ) OR pg_catalog.has_function_privilege(
                'risk_raymand',
                v_mutation_function_oid,
                'EXECUTE'
            ) THEN
                RAISE EXCEPTION
                    'Application role must not directly execute internal trigger functions.';
            END IF;

            IF EXISTS (
                SELECT 1
                FROM pg_catalog.pg_proc AS p
                CROSS JOIN LATERAL pg_catalog.aclexplode(
                    COALESCE(
                        p.proacl,
                        pg_catalog.acldefault('f', p.proowner)
                    )
                ) AS acl
                WHERE p.oid IN (
                    v_record_function_oid,
                    v_mutation_function_oid
                )
                  AND acl.grantee = 0
                  AND acl.privilege_type = 'EXECUTE'
            ) THEN
                RAISE EXCEPTION
                    'PUBLIC must not execute internal trigger functions.';
            END IF;

            /*
             * 10. Validate SELECT policy.
             */
            SELECT COUNT(*)
            INTO v_policy_count
            FROM pg_catalog.pg_policy
            WHERE polrelid = v_events_oid
              AND polname = 'tenant_membership_events_select'
              AND polcmd = 'r'
              AND NOT polpermissive
                  IS DISTINCT FROM FALSE;

            IF v_policy_count <> 1 THEN
                RAISE EXCEPTION
                    'Membership event SELECT policy is missing or duplicated.';
            END IF;

            SELECT
                pg_catalog.pg_get_expr(polqual, polrelid),
                polroles
            INTO
                v_policy_expression,
                v_policy_roles
            FROM pg_catalog.pg_policy
            WHERE polrelid = v_events_oid
              AND polname = 'tenant_membership_events_select'
              AND polcmd = 'r';

            IF v_policy_expression IS NULL
               OR position(
                    'aprm_membership_event_context_valid'
                    IN v_policy_expression
               ) = 0
               OR position(
                    'tenant_id'
                    IN v_policy_expression
               ) = 0
               OR position(
                    'app.tenant_id'
                    IN v_policy_expression
               ) = 0 THEN
                RAISE EXCEPTION
                    'SELECT policy does not enforce tenant-scoped signed context validation.';
            END IF;

            IF NOT (
                v_app_oid = ANY(v_policy_roles)
                OR 0 = ANY(v_policy_roles)
            ) THEN
                RAISE EXCEPTION
                    'SELECT policy does not apply to risk_raymand.';
            END IF;

            /*
             * 11. Reject additional permissive SELECT policies
             * that could broaden application access.
             */
            IF EXISTS (
                SELECT 1
                FROM pg_catalog.pg_policy AS p
                WHERE p.polrelid = v_events_oid
                  AND p.polcmd IN ('r', '*')
                  AND p.polpermissive = TRUE
                  AND (
                      0 = ANY(p.polroles)
                      OR v_app_oid = ANY(p.polroles)
                  )
                  AND p.polname <> 'tenant_membership_events_select'
            ) THEN
                RAISE EXCEPTION
                    'Unexpected permissive SELECT policy may broaden event access.';
            END IF;

            /*
             * 12. Validate required indexes exist and are valid.
             */
            IF NOT EXISTS (
                SELECT 1
                FROM pg_catalog.pg_index
                WHERE indexrelid = pg_catalog.to_regclass(
                    'public.idx_tenant_membership_events_tenant_created'
                )
                  AND indrelid = v_events_oid
                  AND indisvalid = TRUE
                  AND indisready = TRUE
            ) OR NOT EXISTS (
                SELECT 1
                FROM pg_catalog.pg_index
                WHERE indexrelid = pg_catalog.to_regclass(
                    'public.idx_tenant_membership_events_membership_created'
                )
                  AND indrelid = v_events_oid
                  AND indisvalid = TRUE
                  AND indisready = TRUE
            ) OR NOT EXISTS (
                SELECT 1
                FROM pg_catalog.pg_index
                WHERE indexrelid = pg_catalog.to_regclass(
                    'public.idx_tenant_membership_events_actor_created'
                )
                  AND indrelid = v_events_oid
                  AND indisvalid = TRUE
                  AND indisready = TRUE
            ) OR NOT EXISTS (
                SELECT 1
                FROM pg_catalog.pg_index
                WHERE indexrelid = pg_catalog.to_regclass(
                    'public.idx_tenant_membership_events_type_created'
                )
                  AND indrelid = v_events_oid
                  AND indisvalid = TRUE
                  AND indisready = TRUE
            ) OR NOT EXISTS (
                SELECT 1
                FROM pg_catalog.pg_index
                WHERE indexrelid = pg_catalog.to_regclass(
                    'public.idx_tenant_membership_events_correlation'
                )
                  AND indrelid = v_events_oid
                  AND indisvalid = TRUE
                  AND indisready = TRUE
            ) THEN
                RAISE EXCEPTION
                    'One or more membership event indexes are missing or invalid.';
            END IF;

            /*
             * 13. Validate application write restrictions.
             */
            IF pg_catalog.has_table_privilege(
                'risk_raymand',
                v_events_oid,
                'INSERT'
            ) OR pg_catalog.has_table_privilege(
                'risk_raymand',
                v_events_oid,
                'UPDATE'
            ) OR pg_catalog.has_table_privilege(
                'risk_raymand',
                v_events_oid,
                'DELETE'
            ) OR pg_catalog.has_table_privilege(
                'risk_raymand',
                v_events_oid,
                'TRUNCATE'
            ) THEN
                RAISE EXCEPTION
                    'Application role has forbidden event table write privileges.';
            END IF;

            IF NOT pg_catalog.has_table_privilege(
                'risk_raymand',
                v_events_oid,
                'SELECT'
            ) THEN
                RAISE EXCEPTION
                    'Application role is missing event SELECT privilege.';
            END IF;

        END
        $$;
        SQL);
    }

    public function down(): void
    {
        /*
         * Validation-only migration.
         * No database objects or privileges are modified.
         */
    }
};

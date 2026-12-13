
<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    public function up(): void
    {
        /*
         * Prerequisites:
         *
         * - PostgreSQL 15+
         * - Migration executor has sufficient privileges.
         * - aprm_rls_validator exists with:
         *      NOLOGIN
         *      BYPASSRLS
         *      NOSUPERUSER
         * - raymand is the Laravel runtime database role.
         * - Migration 28 has created:
         *      public.aprm_is_valid_tenant_context()
         *
         * Required schema assumptions:
         *
         * tenant_user_memberships:
         *      id, tenant_id, user_id, role_code,
         *      status, expires_at, updated_at
         *
         * users:
         *      id, is_active
         *
         * tenant_roles:
         *      id, tenant_id, role_code, is_active
         *
         * role_permissions:
         *      tenant_id, role_id, permission_id
         *
         * permissions:
         *      id, code
         */

        DB::unprepared(<<<'SQL'

        DO $$
        BEGIN

            /*
             * 1. Validate required database roles.
             */

            IF NOT EXISTS (
                SELECT 1
                FROM pg_roles
                WHERE rolname = 'raymand'
            ) THEN
                RAISE EXCEPTION
                    'Required database role raymand does not exist';
            END IF;

            IF NOT EXISTS (
                SELECT 1
                FROM pg_roles
                WHERE rolname = 'aprm_rls_validator'
                  AND rolcanlogin = FALSE
                  AND rolbypassrls = TRUE
                  AND rolsuper = FALSE
            ) THEN
                RAISE EXCEPTION
                    'aprm_rls_validator must be NOLOGIN, BYPASSRLS and NOSUPERUSER';
            END IF;


            /*
             * 2. Validate required functions.
             */

            IF to_regprocedure(
                'public.aprm_is_valid_tenant_context()'
            ) IS NULL THEN
                RAISE EXCEPTION
                    'Migration 28 function does not exist';
            END IF;


            /*
             * 3. Prevent accidental replacement of an
             *    existing function.
             */

            IF to_regprocedure(
                'public.aprm_assign_tenant_role(uuid,uuid,uuid,text)'
            ) IS NOT NULL THEN
                RAISE EXCEPTION
                    'aprm_assign_tenant_role already exists';
            END IF;


            /*
             * 4. Validate required tables.
             */

            IF to_regclass('public.users') IS NULL
               OR to_regclass('public.tenant_user_memberships') IS NULL
               OR to_regclass('public.tenant_roles') IS NULL
               OR to_regclass('public.role_permissions') IS NULL
               OR to_regclass('public.permissions') IS NULL
               OR to_regclass('public.aprm_context_secrets') IS NULL
            THEN
                RAISE EXCEPTION
                    'One or more required security tables do not exist';
            END IF;

        END;
        $$;


        /*
         * 5. Schema privileges.
         */

        GRANT USAGE
        ON SCHEMA public
        TO aprm_rls_validator, raymand;


        /*
         * 6. Minimum table privileges for the
         *    SECURITY DEFINER owner.
         */

        GRANT SELECT
        ON TABLE
            public.users,
            public.tenant_user_memberships,
            public.tenant_roles,
            public.role_permissions,
            public.permissions,
            public.aprm_context_secrets
        TO aprm_rls_validator;


        GRANT UPDATE (
            role_code,
            updated_at
        )
        ON TABLE public.tenant_user_memberships
        TO aprm_rls_validator;


        /*
         * 7. Restrict tenant context validator execution.
         *
         * The application role needs EXECUTE because
         * EstablishTenantContext invokes this function.
         */

        REVOKE ALL
        ON FUNCTION public.aprm_is_valid_tenant_context()
        FROM PUBLIC;


        GRANT EXECUTE
        ON FUNCTION public.aprm_is_valid_tenant_context()
        TO raymand;


        /*
         * 8. Ensure the context validator is owned by
         *    the dedicated BYPASSRLS role.
         */

        ALTER FUNCTION public.aprm_is_valid_tenant_context()
        OWNER TO aprm_rls_validator;


        /*
         * 9. Create secure tenant role assignment function.
         */

        CREATE FUNCTION public.aprm_assign_tenant_role(
            p_tenant_id uuid,
            p_actor_membership_id uuid,
            p_target_membership_id uuid,
            p_target_role_code text
        )
        RETURNS jsonb
        LANGUAGE plpgsql
        SECURITY DEFINER
        SET search_path = pg_catalog, public
        AS $function$

        DECLARE

            v_context_tenant text;
            v_context_user text;

            v_actor_user_id uuid;
            v_actor_role_code text;
            v_actor_role_id uuid;

            v_target_user_id uuid;
            v_previous_role_code text;
            v_previous_role_id uuid;

            v_target_role_id uuid;

        BEGIN

            /*
             * 1. Validate arguments.
             */

            IF p_tenant_id IS NULL
               OR p_actor_membership_id IS NULL
               OR p_target_membership_id IS NULL
               OR p_target_role_code IS NULL
            THEN
                RAISE EXCEPTION
                    'Required tenant role assignment arguments are missing'
                    USING ERRCODE = '22004';
            END IF;


            IF p_target_role_code !~ '^[A-Z][A-Z0-9_]{1,49}$'
            THEN
                RAISE EXCEPTION
                    'Invalid target role code'
                    USING ERRCODE = '22023';
            END IF;


            /*
             * OWNER must never be assigned through
             * ordinary membership management.
             */

            IF p_target_role_code = 'OWNER'
            THEN
                RAISE EXCEPTION
                    'OWNER role cannot be assigned through this function'
                    USING ERRCODE = '42501';
            END IF;


            /*
             * 2. Validate signed tenant context.
             *
             * The validator checks:
             * - HMAC signature
             * - Context expiration
             * - Transaction binding
             * - Active membership
             */

            IF public.aprm_is_valid_tenant_context()
               IS DISTINCT FROM TRUE
            THEN
                RAISE EXCEPTION
                    'Invalid or expired tenant context'
                    USING ERRCODE = '42501';
            END IF;


            v_context_tenant :=
                NULLIF(
                    current_setting('app.tenant_id', TRUE),
                    ''
                );

            v_context_user :=
                NULLIF(
                    current_setting('app.user_id', TRUE),
                    ''
                );


            IF v_context_tenant IS NULL
               OR v_context_user IS NULL
            THEN
                RAISE EXCEPTION
                    'Tenant context variables are missing'
                    USING ERRCODE = '42501';
            END IF;


            IF v_context_tenant::uuid <> p_tenant_id
            THEN
                RAISE EXCEPTION
                    'Tenant context does not match requested tenant'
                    USING ERRCODE = '42501';
            END IF;


            /*
             * 3. Serialize tenant RBAC operations.
             *
             * GrantRolePermissions and
             * RevokeRolePermissions must use the same
             * advisory lock key.
             */

            PERFORM pg_advisory_xact_lock(
                hashtextextended(p_tenant_id::text, 0)
            );


            /*
             * 4. Lock and validate actor membership.
             */

            SELECT
                membership.user_id,
                membership.role_code

            INTO
                v_actor_user_id,
                v_actor_role_code

            FROM public.tenant_user_memberships AS membership

            WHERE membership.id = p_actor_membership_id
              AND membership.tenant_id = p_tenant_id
              AND membership.user_id = v_context_user::uuid
              AND membership.status = 'ACTIVE'
              AND (
                    membership.expires_at IS NULL
                    OR membership.expires_at > CURRENT_TIMESTAMP
              )

            FOR UPDATE;


            IF NOT FOUND
            THEN
                RAISE EXCEPTION
                    'Actor membership is invalid or inactive'
                    USING ERRCODE = '42501';
            END IF;


            /*
             * 5. Validate actor user account.
             */

            IF NOT EXISTS (
                SELECT 1
                FROM public.users AS u
                WHERE u.id = v_actor_user_id
                  AND u.is_active = TRUE
            )
            THEN
                RAISE EXCEPTION
                    'Actor user account is inactive'
                    USING ERRCODE = '42501';
            END IF;


            /*
             * 6. Resolve active actor role.
             */

            SELECT r.id

            INTO v_actor_role_id

            FROM public.tenant_roles AS r

            WHERE r.tenant_id = p_tenant_id
              AND r.role_code = v_actor_role_code
              AND r.is_active = TRUE;


            IF NOT FOUND
            THEN
                RAISE EXCEPTION
                    'Actor role is invalid or inactive'
                    USING ERRCODE = '42501';
            END IF;


            /*
             * 7. Actor must possess user.manage.
             */

            IF NOT EXISTS (

                SELECT 1

                FROM public.role_permissions AS rp

                INNER JOIN public.permissions AS p
                    ON p.id = rp.permission_id

                WHERE rp.tenant_id = p_tenant_id
                  AND rp.role_id = v_actor_role_id
                  AND p.code = 'user.manage'

            )
            THEN
                RAISE EXCEPTION
                    'Actor lacks user.manage permission'
                    USING ERRCODE = '42501';
            END IF;


            /*
             * 8. Lock and validate target membership.
             */

            SELECT
                membership.user_id,
                membership.role_code

            INTO
                v_target_user_id,
                v_previous_role_code

            FROM public.tenant_user_memberships AS membership

            WHERE membership.id = p_target_membership_id
              AND membership.tenant_id = p_tenant_id
              AND membership.status = 'ACTIVE'
              AND (
                    membership.expires_at IS NULL
                    OR membership.expires_at > CURRENT_TIMESTAMP
              )

            FOR UPDATE;


            IF NOT FOUND
            THEN
                RAISE EXCEPTION
                    'Target membership is invalid or inactive'
                    USING ERRCODE = '42501';
            END IF;


            /*
             * 9. Prevent self role modification.
             */

            IF v_actor_user_id = v_target_user_id
            THEN
                RAISE EXCEPTION
                    'Actors cannot change their own tenant role'
                    USING ERRCODE = '42501';
            END IF;


            /*
             * 10. Prevent modification of OWNER membership.
             */

            IF v_previous_role_code = 'OWNER'
            THEN
                RAISE EXCEPTION
                    'OWNER membership cannot be modified through this function'
                    USING ERRCODE = '42501';
            END IF;


            /*
             * 11. Validate target user account.
             */

            IF NOT EXISTS (
                SELECT 1
                FROM public.users AS u
                WHERE u.id = v_target_user_id
                  AND u.is_active = TRUE
            )
            THEN
                RAISE EXCEPTION
                    'Target user account is inactive'
                    USING ERRCODE = '42501';
            END IF;


            /*
             * 12. Resolve target role.
             */

            SELECT r.id

            INTO v_target_role_id

            FROM public.tenant_roles AS r

            WHERE r.tenant_id = p_tenant_id
              AND r.role_code = p_target_role_code
              AND r.is_active = TRUE;


            IF NOT FOUND
            THEN
                RAISE EXCEPTION
                    'Target role does not exist or is inactive'
                    USING ERRCODE = '22023';
            END IF;


            /*
             * 13. Prevent privilege escalation.
             *
             * Actor cannot assign permissions that
             * the actor does not currently possess.
             */

            IF EXISTS (

                SELECT 1

                FROM public.role_permissions AS target_rp

                INNER JOIN public.permissions AS target_p
                    ON target_p.id = target_rp.permission_id

                WHERE target_rp.tenant_id = p_tenant_id
                  AND target_rp.role_id = v_target_role_id

                  AND NOT EXISTS (

                      SELECT 1

                      FROM public.role_permissions AS actor_rp

                      INNER JOIN public.permissions AS actor_p
                          ON actor_p.id = actor_rp.permission_id

                      WHERE actor_rp.tenant_id = p_tenant_id
                        AND actor_rp.role_id = v_actor_role_id
                        AND actor_p.code = target_p.code

                  )

            )
            THEN
                RAISE EXCEPTION
                    'Actor cannot assign permissions they do not possess'
                    USING ERRCODE = '42501';
            END IF;


            /*
             * 14. Protect the last active user.manage administrator.
             *
             * If the target currently has user.manage
             * and the new role does not, another active
             * administrator must remain.
             */

            IF EXISTS (

                SELECT 1

                FROM public.tenant_roles AS old_role

                INNER JOIN public.role_permissions AS old_rp
                    ON old_rp.tenant_id = old_role.tenant_id
                   AND old_rp.role_id = old_role.id

                INNER JOIN public.permissions AS old_p
                    ON old_p.id = old_rp.permission_id

                WHERE old_role.tenant_id = p_tenant_id
                  AND old_role.role_code = v_previous_role_code
                  AND old_role.is_active = TRUE
                  AND old_p.code = 'user.manage'

            )

            AND NOT EXISTS (

                SELECT 1

                FROM public.role_permissions AS new_rp

                INNER JOIN public.permissions AS new_p
                    ON new_p.id = new_rp.permission_id

                WHERE new_rp.tenant_id = p_tenant_id
                  AND new_rp.role_id = v_target_role_id
                  AND new_p.code = 'user.manage'

            )

            AND NOT EXISTS (

                SELECT 1

                FROM public.tenant_user_memberships AS other_membership

                INNER JOIN public.users AS other_user
                    ON other_user.id = other_membership.user_id

                INNER JOIN public.tenant_roles AS other_role
                    ON other_role.tenant_id = other_membership.tenant_id
                   AND other_role.role_code = other_membership.role_code

                INNER JOIN public.role_permissions AS other_rp
                    ON other_rp.tenant_id = other_role.tenant_id
                   AND other_rp.role_id = other_role.id

                INNER JOIN public.permissions AS other_p
                    ON other_p.id = other_rp.permission_id

                WHERE other_membership.tenant_id = p_tenant_id
                  AND other_membership.id <> p_target_membership_id
                  AND other_membership.status = 'ACTIVE'

                  AND (
                        other_membership.expires_at IS NULL
                        OR other_membership.expires_at > CURRENT_TIMESTAMP
                  )

                  AND other_user.is_active = TRUE
                  AND other_role.is_active = TRUE
                  AND other_p.code = 'user.manage'

            )
            THEN
                RAISE EXCEPTION
                    'Cannot remove the last active tenant administrator'
                    USING ERRCODE = '42501';
            END IF;


            /*
             * 15. Update membership role.
             *
             * This function is SECURITY DEFINER.
             * The application role does not need
             * direct UPDATE permission on the table.
             */

            UPDATE public.tenant_user_memberships

            SET
                role_code = p_target_role_code,
                updated_at = CURRENT_TIMESTAMP

            WHERE id = p_target_membership_id
              AND tenant_id = p_tenant_id;


            IF NOT FOUND
            THEN
                RAISE EXCEPTION
                    'Tenant role assignment failed'
                    USING ERRCODE = '40001';
            END IF;


            /*
             * 16. Return structured result.
             */

            RETURN jsonb_build_object(
                'membership_id', p_target_membership_id,
                'user_id', v_target_user_id,
                'previous_role_code', v_previous_role_code,
                'new_role_code', p_target_role_code
            );

        END;

        $function$;


        /*
         * 17. Assign secure function ownership.
         */

        ALTER FUNCTION public.aprm_assign_tenant_role(
            uuid,
            uuid,
            uuid,
            text
        )
        OWNER TO aprm_rls_validator;


        /*
         * 18. Restrict function execution.
         */

        REVOKE ALL
        ON FUNCTION public.aprm_assign_tenant_role(
            uuid,
            uuid,
            uuid,
            text
        )
        FROM PUBLIC;


        GRANT EXECUTE
        ON FUNCTION public.aprm_assign_tenant_role(
            uuid,
            uuid,
            uuid,
            text
        )
        TO raymand;

        SQL);
    }


    public function down(): void
    {
        DB::unprepared(<<<'SQL'

        REVOKE ALL
        ON FUNCTION public.aprm_assign_tenant_role(
            uuid,
            uuid,
            uuid,
            text
        )
        FROM PUBLIC;


        REVOKE EXECUTE
        ON FUNCTION public.aprm_assign_tenant_role(
            uuid,
            uuid,
            uuid,
            text
        )
        FROM raymand;


        DROP FUNCTION IF EXISTS
        public.aprm_assign_tenant_role(
            uuid,
            uuid,
            uuid,
            text
        );

        SQL);
    }
};

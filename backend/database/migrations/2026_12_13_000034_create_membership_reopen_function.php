
<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    public function up(): void
    {
        DB::unprepared(<<<'SQL'

        /*
         * 1. Security preflight.
         */

        DO $$
        DECLARE
            v_trigger_count integer;
        BEGIN

            IF NOT EXISTS (
                SELECT 1
                FROM pg_roles
                WHERE rolname = 'risk_raymand'
                  AND rolcanlogin = TRUE
                  AND rolsuper = FALSE
                  AND rolbypassrls = FALSE
            ) THEN
                RAISE EXCEPTION
                    'Invalid risk_raymand role configuration';
            END IF;

            IF NOT EXISTS (
                SELECT 1
                FROM pg_roles
                WHERE rolname = 'aprm_rls_validator'
                  AND rolcanlogin = FALSE
                  AND rolsuper = FALSE
                  AND rolbypassrls = TRUE
            ) THEN
                RAISE EXCEPTION
                    'Invalid aprm_rls_validator role configuration';
            END IF;

            IF to_regprocedure(
                'public.aprm_is_valid_tenant_context()'
            ) IS NULL THEN
                RAISE EXCEPTION
                    'Tenant context validator is missing';
            END IF;

            IF to_regprocedure(
                'public.aprm_record_membership_event()'
            ) IS NULL THEN
                RAISE EXCEPTION
                    'Membership event trigger function is missing';
            END IF;

            IF to_regclass(
                'public.tenant_user_memberships'
            ) IS NULL
            OR to_regclass(
                'public.tenant_membership_events'
            ) IS NULL
            OR to_regclass(
                'public.tenant_roles'
            ) IS NULL
            OR to_regclass(
                'public.role_permissions'
            ) IS NULL
            OR to_regclass(
                'public.permissions'
            ) IS NULL
            OR to_regclass(
                'public.users'
            ) IS NULL
            THEN
                RAISE EXCEPTION
                    'One or more required tables are missing';
            END IF;

            /*
             * Accept either historical trigger name.
             * Exactly one valid trigger must exist.
             */

            SELECT COUNT(*)
            INTO v_trigger_count
            FROM pg_trigger t
            JOIN pg_class c
              ON c.oid = t.tgrelid
            JOIN pg_namespace n
              ON n.oid = c.relnamespace
            WHERE n.nspname = 'public'
              AND c.relname = 'tenant_user_memberships'
              AND t.tgname IN (
                  'trg_record_membership_event',
                  'trg_aprm_record_membership_event'
              )
              AND NOT t.tgisinternal
              AND t.tgenabled <> 'D'
              AND (t.tgtype & 1) = 1
              AND (t.tgtype & 2) = 0
              AND (t.tgtype & 4) = 4
              AND (t.tgtype & 8) = 0
              AND (t.tgtype & 16) = 16
              AND (t.tgtype & 32) = 0
              AND (t.tgtype & 64) = 0;

            IF v_trigger_count <> 1 THEN
                RAISE EXCEPTION
                    'Expected exactly one valid AFTER ROW INSERT OR UPDATE membership event trigger; found %',
                    v_trigger_count;
            END IF;

            IF NOT EXISTS (
                SELECT 1
                FROM information_schema.columns
                WHERE table_schema = 'public'
                  AND table_name = 'users'
                  AND column_name = 'is_active'
            ) THEN
                RAISE EXCEPTION
                    'users.is_active is missing';
            END IF;

            IF NOT EXISTS (
                SELECT 1
                FROM information_schema.columns
                WHERE table_schema = 'public'
                  AND table_name = 'tenant_roles'
                  AND column_name = 'is_active'
            ) THEN
                RAISE EXCEPTION
                    'tenant_roles.is_active is missing';
            END IF;

            IF NOT EXISTS (
                SELECT 1
                FROM pg_constraint
                WHERE conrelid =
                    'public.tenant_membership_events'::regclass
                  AND conname =
                    'chk_membership_events_type'
            ) THEN
                RAISE EXCEPTION
                    'Membership event type constraint is missing';
            END IF;

            /*
             * Check that both newer event types are allowed.
             */

            IF NOT EXISTS (
                SELECT 1
                FROM pg_constraint
                WHERE conrelid =
                    'public.tenant_membership_events'::regclass
                  AND conname =
                    'chk_membership_events_type'
                  AND pg_get_constraintdef(oid)
                      LIKE '%REINVITED%'
                  AND pg_get_constraintdef(oid)
                      LIKE '%REACTIVATED%'
            ) THEN
                RAISE EXCEPTION
                    'Migration33 event types are not available';
            END IF;

            /*
             * Prevent direct or indirect membership
             * of the application role in validator.
             */

            IF EXISTS (
                WITH RECURSIVE role_tree(role_oid) AS (
                    SELECT r.oid
                    FROM pg_roles r
                    WHERE r.rolname = 'risk_raymand'

                    UNION

                    SELECT m.roleid
                    FROM pg_auth_members m
                    JOIN role_tree rt
                      ON m.member = rt.role_oid
                )
                SELECT 1
                FROM role_tree rt
                JOIN pg_roles r
                  ON r.oid = rt.role_oid
                WHERE r.rolname = 'aprm_rls_validator'
            ) THEN
                RAISE EXCEPTION
                    'risk_raymand must not inherit aprm_rls_validator';
            END IF;

            IF to_regprocedure(
                'public.aprm_reopen_tenant_membership(uuid,uuid,uuid,text,text,timestamp with time zone)'
            ) IS NOT NULL THEN
                RAISE EXCEPTION
                    'aprm_reopen_tenant_membership already exists';
            END IF;

        END;
        $$;


        /*
         * 2. Minimum validator privileges.
         */

        GRANT USAGE
        ON SCHEMA public
        TO aprm_rls_validator;

        GRANT EXECUTE
        ON FUNCTION public.aprm_is_valid_tenant_context()
        TO aprm_rls_validator;

        GRANT SELECT
        ON TABLE
            public.users,
            public.tenant_user_memberships,
            public.tenant_roles,
            public.role_permissions,
            public.permissions
        TO aprm_rls_validator;

        GRANT INSERT
        ON TABLE public.tenant_membership_events
        TO aprm_rls_validator;

        GRANT UPDATE (
            status,
            role_code,
            invited_by,
            invited_at,
            expires_at
        )
        ON TABLE public.tenant_user_memberships
        TO aprm_rls_validator;


        /*
         * 3. Create secure membership reopening function.
         */

        CREATE FUNCTION public.aprm_reopen_tenant_membership(

            p_tenant_id uuid,

            p_actor_membership_id uuid,

            p_target_membership_id uuid,

            p_action text,

            p_role_code text DEFAULT NULL,

            p_expires_at timestamptz DEFAULT NULL

        )

        RETURNS jsonb

        LANGUAGE plpgsql

        SECURITY DEFINER

        SET search_path = pg_catalog, pg_temp

        AS $function$

        DECLARE

            v_context_user_id uuid;
            v_context_tenant_id uuid;

            v_actor_user_id uuid;
            v_actor_role_code text;

            v_target_user_id uuid;
            v_target_status text;
            v_target_role_code text;
            v_target_invited_at timestamptz;
            v_target_expires_at timestamptz;

            v_new_role_code text;
            v_new_status text;

            v_actor_has_user_manage boolean;
            v_actor_has_role_assign boolean;

            v_role_is_active boolean;
            v_role_exists boolean;

            v_role_is_authorized boolean;

            v_event_id uuid;

        BEGIN

            /*
             * 3.1 Validate parameters.
             */

            IF p_tenant_id IS NULL
               OR p_actor_membership_id IS NULL
               OR p_target_membership_id IS NULL
            THEN
                RAISE EXCEPTION
                    'Required membership parameters are missing'
                    USING ERRCODE = '22004';
            END IF;

            IF p_action NOT IN (
                'REINVITE',
                'REACTIVATE'
            ) THEN
                RAISE EXCEPTION
                    'Unsupported membership action: %',
                    p_action
                    USING ERRCODE = '22023';
            END IF;

            IF p_actor_membership_id =
               p_target_membership_id
            THEN
                RAISE EXCEPTION
                    'Self membership reopening is not allowed'
                    USING ERRCODE = '42501';
            END IF;


            /*
             * 3.2 Validate signed tenant context.
             */

            IF public.aprm_is_valid_tenant_context()
               IS DISTINCT FROM TRUE
            THEN
                RAISE EXCEPTION
                    'Invalid signed tenant context'
                    USING ERRCODE = '42501';
            END IF;

            v_context_user_id :=
                NULLIF(
                    pg_catalog.current_setting(
                        'app.user_id',
                        TRUE
                    ),
                    ''
                )::uuid;

            v_context_tenant_id :=
                NULLIF(
                    pg_catalog.current_setting(
                        'app.tenant_id',
                        TRUE
                    ),
                    ''
                )::uuid;

            IF v_context_user_id IS NULL
               OR v_context_tenant_id IS NULL
               OR v_context_tenant_id <> p_tenant_id
            THEN
                RAISE EXCEPTION
                    'Signed tenant context does not match request'
                    USING ERRCODE = '42501';
            END IF;


            /*
             * 3.3 Serialize tenant RBAC lifecycle operations.
             *
             * This lock must be shared by Migration30,
             * Migration31 and all other RBAC mutation functions.
             */

            PERFORM pg_catalog.pg_advisory_xact_lock(
                pg_catalog.hashtextextended(
                    p_tenant_id::text,
                    0
                )
            );


            /*
             * 3.4 Validate actor account and membership.
             */

            SELECT
                m.user_id,
                m.role_code
            INTO
                v_actor_user_id,
                v_actor_role_code
            FROM public.tenant_user_memberships m
            JOIN public.users u
              ON u.id = m.user_id
            WHERE m.id = p_actor_membership_id
              AND m.tenant_id = p_tenant_id
              AND m.user_id = v_context_user_id
              AND m.status = 'ACTIVE'
              AND u.is_active = TRUE
              AND (
                  m.expires_at IS NULL
                  OR m.expires_at > CURRENT_TIMESTAMP
              )
            FOR UPDATE OF m;

            IF NOT FOUND THEN
                RAISE EXCEPTION
                    'Actor membership is invalid or inactive'
                    USING ERRCODE = '42501';
            END IF;


            /*
             * 3.5 Check actor permissions.
             */

            SELECT EXISTS (
                SELECT 1
                FROM public.tenant_roles tr
                JOIN public.role_permissions rp
                  ON rp.tenant_id = tr.tenant_id
                 AND rp.role_id = tr.id
                JOIN public.permissions p
                  ON p.id = rp.permission_id
                WHERE tr.tenant_id = p_tenant_id
                  AND tr.role_code = v_actor_role_code
                  AND tr.is_active = TRUE
                  AND p.code = 'user.manage'
            )
            INTO v_actor_has_user_manage;

            IF NOT v_actor_has_user_manage THEN
                RAISE EXCEPTION
                    'Actor lacks user.manage permission'
                    USING ERRCODE = '42501';
            END IF;


            SELECT EXISTS (
                SELECT 1
                FROM public.tenant_roles tr
                JOIN public.role_permissions rp
                  ON rp.tenant_id = tr.tenant_id
                 AND rp.role_id = tr.id
                JOIN public.permissions p
                  ON p.id = rp.permission_id
                WHERE tr.tenant_id = p_tenant_id
                  AND tr.role_code = v_actor_role_code
                  AND tr.is_active = TRUE
                  AND p.code = 'role.assign_permissions'
            )
            INTO v_actor_has_role_assign;


            /*
             * 3.6 Lock and load target membership.
             */

            SELECT
                m.user_id,
                m.status,
                m.role_code,
                m.invited_at,
                m.expires_at
            INTO
                v_target_user_id,
                v_target_status,
                v_target_role_code,
                v_target_invited_at,
                v_target_expires_at
            FROM public.tenant_user_memberships m
            WHERE m.id = p_target_membership_id
              AND m.tenant_id = p_tenant_id
            FOR UPDATE;

            IF NOT FOUND THEN
                RAISE EXCEPTION
                    'Target membership not found'
                    USING ERRCODE = 'P0002';
            END IF;

            IF v_target_user_id = v_actor_user_id THEN
                RAISE EXCEPTION
                    'Self membership reopening is not allowed'
                    USING ERRCODE = '42501';
            END IF;


            /*
             * 3.7 REINVITE operation.
             */

            IF p_action = 'REINVITE' THEN

                IF v_target_status <> 'REVOKED'
                   AND NOT (
                       v_target_status = 'INVITED'
                       AND v_target_expires_at IS NOT NULL
                       AND v_target_expires_at <= CURRENT_TIMESTAMP
                   )
                THEN
                    RAISE EXCEPTION
                        'Only revoked or expired invited memberships can be reinvited'
                        USING ERRCODE = '23514';
                END IF;

                IF p_role_code IS NULL
                   OR p_expires_at IS NULL
                THEN
                    RAISE EXCEPTION
                        'REINVITE requires role_code and expires_at'
                        USING ERRCODE = '22004';
                END IF;

                IF p_expires_at <= CURRENT_TIMESTAMP THEN
                    RAISE EXCEPTION
                        'Invitation expiry must be in the future'
                        USING ERRCODE = '22007';
                END IF;

                IF p_role_code !~ '^[A-Z][A-Z0-9_]{1,49}$' THEN
                    RAISE EXCEPTION
                        'Invalid role code'
                        USING ERRCODE = '22023';
                END IF;

                IF p_role_code = 'OWNER' THEN
                    RAISE EXCEPTION
                        'OWNER role cannot be assigned through REINVITE'
                        USING ERRCODE = '42501';
                END IF;


                /*
                 * Role changes require explicit role assignment permission.
                 */

                IF p_role_code IS DISTINCT FROM
                   v_target_role_code
                   AND NOT v_actor_has_role_assign
                THEN
                    RAISE EXCEPTION
                        'Actor lacks role.assign_permissions permission'
                        USING ERRCODE = '42501';
                END IF;


                /*
                 * Validate requested tenant role.
                 */

                SELECT tr.is_active
                INTO v_role_is_active
                FROM public.tenant_roles tr
                WHERE tr.tenant_id = p_tenant_id
                  AND tr.role_code = p_role_code;

                IF NOT FOUND OR v_role_is_active IS DISTINCT FROM TRUE THEN
                    RAISE EXCEPTION
                        'Requested role does not exist or is inactive'
                        USING ERRCODE = '23514';
                END IF;


                /*
                 * Prevent privilege escalation.
                 *
                 * The target role must not contain any permission
                 * that the actor does not possess.
                 */

                SELECT NOT EXISTS (
                    SELECT 1
                    FROM public.tenant_roles target_role
                    JOIN public.role_permissions target_rp
                      ON target_rp.tenant_id =
                         target_role.tenant_id
                     AND target_rp.role_id =
                         target_role.id
                    JOIN public.permissions target_permission
                      ON target_permission.id =
                         target_rp.permission_id
                    WHERE target_role.tenant_id = p_tenant_id
                      AND target_role.role_code = p_role_code
                      AND NOT EXISTS (
                          SELECT 1
                          FROM public.tenant_roles actor_role
                          JOIN public.role_permissions actor_rp
                            ON actor_rp.tenant_id =
                               actor_role.tenant_id
                           AND actor_rp.role_id =
                               actor_role.id
                          JOIN public.permissions actor_permission
                            ON actor_permission.id =
                               actor_rp.permission_id
                          WHERE actor_role.tenant_id = p_tenant_id
                            AND actor_role.role_code =
                                v_actor_role_code
                            AND actor_role.is_active = TRUE
                            AND actor_permission.code =
                                target_permission.code
                      )
                )
                INTO v_role_is_authorized;

                IF NOT v_role_is_authorized THEN
                    RAISE EXCEPTION
                        'Requested role exceeds actor privileges'
                        USING ERRCODE = '42501';
                END IF;


                /*
                 * Reopen the existing membership row.
                 */

                UPDATE public.tenant_user_memberships
                SET
                    status = 'INVITED',
                    role_code = p_role_code,
                    invited_by = v_actor_user_id,
                    invited_at = CURRENT_TIMESTAMP,
                    expires_at = p_expires_at,
                    suspended_at = NULL,
                    revoked_at = NULL,
                    updated_at = CURRENT_TIMESTAMP
                WHERE id = p_target_membership_id
                  AND tenant_id = p_tenant_id;


                /*
                 * Expired INVITED -> INVITED has no status transition.
                 * The trigger therefore does not create an event.
                 * Record this reinvitation explicitly.
                 *
                 * REVOKED -> INVITED is already recorded by the trigger.
                 */

                IF v_target_status = 'INVITED' THEN

                    INSERT INTO public.tenant_membership_events (
                        id,
                        tenant_id,
                        membership_id,
                        actor_user_id,
                        event_type,
                        previous_status,
                        new_status,
                        previous_role_code,
                        new_role_code,
                        occurred_at,
                        metadata
                    )
                    VALUES (
                        pg_catalog.gen_random_uuid(),
                        p_tenant_id,
                        p_target_membership_id,
                        v_actor_user_id,
                        'REINVITED',
                        'INVITED',
                        'INVITED',
                        v_target_role_code,
                        p_role_code,
                        CURRENT_TIMESTAMP,
                        pg_catalog.jsonb_build_object(
                            'reason',
                            'EXPIRED_INVITATION_REOPENED'
                        )
                    );

                END IF;


                RETURN pg_catalog.jsonb_build_object(
                    'success', TRUE,
                    'action', 'REINVITE',
                    'tenant_id', p_tenant_id,
                    'membership_id', p_target_membership_id,
                    'user_id', v_target_user_id,
                    'status', 'INVITED',
                    'role_code', p_role_code,
                    'expires_at', p_expires_at
                );

            END IF;


            /*
             * 3.8 REACTIVATE operation.
             */

            IF p_action = 'REACTIVATE' THEN

                IF v_target_status <> 'SUSPENDED' THEN
                    RAISE EXCEPTION
                        'Only suspended memberships can be reactivated'
                        USING ERRCODE = '23514';
                END IF;

                IF p_role_code IS NOT NULL
                   OR p_expires_at IS NOT NULL
                THEN
                    RAISE EXCEPTION
                        'REACTIVATE does not accept role_code or expires_at'
                        USING ERRCODE = '22023';
                END IF;


                /*
                 * A suspended membership that has expired
                 * must not be reactivated.
                 */

                IF v_target_expires_at IS NOT NULL
                   AND v_target_expires_at <= CURRENT_TIMESTAMP
                THEN
                    RAISE EXCEPTION
                        'Expired suspended membership cannot be reactivated'
                        USING ERRCODE = '23514';
                END IF;


                /*
                 * Existing role must still be active.
                 */

                SELECT tr.is_active
                INTO v_role_is_active
                FROM public.tenant_roles tr
                WHERE tr.tenant_id = p_tenant_id
                  AND tr.role_code = v_target_role_code;

                IF NOT FOUND
                   OR v_role_is_active IS DISTINCT FROM TRUE
                THEN
                    RAISE EXCEPTION
                        'Membership role is missing or inactive'
                        USING ERRCODE = '23514';
                END IF;


                UPDATE public.tenant_user_memberships
                SET
                    status = 'ACTIVE',
                    suspended_at = NULL,
                    updated_at = CURRENT_TIMESTAMP
                WHERE id = p_target_membership_id
                  AND tenant_id = p_tenant_id;


                /*
                 * The AFTER UPDATE trigger records REACTIVATED.
                 */

                RETURN pg_catalog.jsonb_build_object(
                    'success', TRUE,
                    'action', 'REACTIVATE',
                    'tenant_id', p_tenant_id,
                    'membership_id', p_target_membership_id,
                    'user_id', v_target_user_id,
                    'status', 'ACTIVE',
                    'role_code', v_target_role_code
                );

            END IF;


            RAISE EXCEPTION
                'Unsupported membership action'
                USING ERRCODE = '22023';

        END;

        $function$;


        /*
         * 4. Transfer ownership.
         */

        GRANT CREATE
        ON SCHEMA public
        TO aprm_rls_validator;

        ALTER FUNCTION
            public.aprm_reopen_tenant_membership(
                uuid,
                uuid,
                uuid,
                text,
                text,
                timestamptz
            )
        OWNER TO aprm_rls_validator;

        REVOKE CREATE
        ON SCHEMA public
        FROM aprm_rls_validator;


        /*
         * 5. Restrict execution.
         */

        REVOKE ALL
        ON FUNCTION
            public.aprm_reopen_tenant_membership(
                uuid,
                uuid,
                uuid,
                text,
                text,
                timestamptz
            )
        FROM PUBLIC;

        GRANT EXECUTE
        ON FUNCTION
            public.aprm_reopen_tenant_membership(
                uuid,
                uuid,
                uuid,
                text,
                text,
                timestamptz
            )
        TO risk_raymand;

        SQL);
    }


    public function down(): void
    {
        DB::unprepared(<<<'SQL'

        REVOKE ALL
        ON FUNCTION
            public.aprm_reopen_tenant_membership(
                uuid,
                uuid,
                uuid,
                text,
                text,
                timestamptz
            )
        FROM risk_raymand;

        REVOKE ALL
        ON FUNCTION
            public.aprm_reopen_tenant_membership(
                uuid,
                uuid,
                uuid,
                text,
                text,
                timestamptz
            )
        FROM PUBLIC;

        DROP FUNCTION IF EXISTS
            public.aprm_reopen_tenant_membership(
                uuid,
                uuid,
                uuid,
                text,
                text,
                timestamptz
            );

        SQL);
    }
};

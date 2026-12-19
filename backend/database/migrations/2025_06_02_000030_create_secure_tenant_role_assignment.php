
<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    public function up(): void
    {
        DB::unprepared(<<<'SQL'

        /*
         * Prerequisites:
         * PostgreSQL 15+
         * aprm_rls_validator: NOLOGIN, BYPASSRLS, NOSUPERUSER
         * risk_raymand: LOGIN, NOBYPASSRLS, NOSUPERUSER
         * Migration 28: aprm_is_valid_tenant_context()
         */

        /*
         * 1. Security preflight.
         */

        DO $$
        BEGIN

            IF NOT EXISTS (
                SELECT 1
                FROM pg_roles
                WHERE rolname = 'risk_raymand'
                  AND rolcanlogin = TRUE
                  AND rolbypassrls = FALSE
                  AND rolsuper = FALSE
            ) THEN
                RAISE EXCEPTION
                    'risk_raymand must be LOGIN, NOSUPERUSER and NOBYPASSRLS';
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
             * Prevent direct or indirect membership
             * of application role in validator role.
             */

            IF EXISTS (
                WITH RECURSIVE role_membership AS (
                    SELECT
                        am.member,
                        am.roleid,
                        ARRAY[
                            am.member,
                            am.roleid
                        ]::oid[] AS role_path
                    FROM pg_auth_members am

                    UNION ALL

                    SELECT
                        rm.member,
                        am.roleid,
                        rm.role_path || am.roleid
                    FROM role_membership rm
                    JOIN pg_auth_members am
                        ON am.member = rm.roleid
                    WHERE NOT am.roleid = ANY(rm.role_path)
                )
                SELECT 1
                FROM role_membership rm
                JOIN pg_roles member_role
                    ON member_role.oid = rm.member
                JOIN pg_roles granted_role
                    ON granted_role.oid = rm.roleid
                WHERE member_role.rolname = 'risk_raymand'
                  AND granted_role.rolname = 'aprm_rls_validator'
            ) THEN
                RAISE EXCEPTION
                    'risk_raymand must not have direct or indirect aprm_rls_validator membership';
            END IF;

            IF to_regprocedure(
                'public.aprm_is_valid_tenant_context()'
            ) IS NULL THEN
                RAISE EXCEPTION
                    'Migration 28 function does not exist';
            END IF;

            IF to_regprocedure(
                'public.aprm_assign_tenant_role(uuid,uuid,uuid,text)'
            ) IS NOT NULL THEN
                RAISE EXCEPTION
                    'aprm_assign_tenant_role already exists';
            END IF;

            /*
             * Correct secret table name:
             * Created by Migration 28.
             */

            IF to_regclass('public.users') IS NULL
               OR to_regclass('public.tenant_user_memberships') IS NULL
               OR to_regclass('public.tenant_roles') IS NULL
               OR to_regclass('public.role_permissions') IS NULL
               OR to_regclass('public.permissions') IS NULL
               OR to_regclass('public.aprm_tenant_context_secrets') IS NULL
            THEN
                RAISE EXCEPTION
                    'One or more required security tables do not exist';
            END IF;

            IF NOT EXISTS (
                SELECT 1
                FROM public.permissions
                WHERE code = 'user.manage'
            ) THEN
                RAISE EXCEPTION
                    'Required permission user.manage is missing';
            END IF;

            IF NOT EXISTS (
                SELECT 1
                FROM public.permissions
                WHERE code = 'role.assign_permissions'
            ) THEN
                RAISE EXCEPTION
                    'Required permission role.assign_permissions is missing';
            END IF;

            IF (
                SELECT COUNT(*)
                FROM information_schema.columns
                WHERE table_schema = 'public'
                  AND table_name = 'tenant_user_memberships'
                  AND column_name IN (
                      'id',
                      'tenant_id',
                      'user_id',
                      'role_code',
                      'status',
                      'expires_at',
                      'updated_at'
                  )
            ) <> 7 THEN
                RAISE EXCEPTION
                    'Required tenant_user_memberships columns are missing';
            END IF;

            IF NOT EXISTS (
                SELECT 1
                FROM information_schema.columns
                WHERE table_schema = 'public'
                  AND table_name = 'users'
                  AND column_name = 'is_active'
            ) THEN
                RAISE EXCEPTION
                    'users.is_active column is missing';
            END IF;

        END;
        $$;

        /*
         * 2. Schema privileges.
         */

        GRANT USAGE
        ON SCHEMA public
        TO aprm_rls_validator, risk_raymand;

        /*
         * 3. Minimum table privileges for
         *    SECURITY DEFINER owner.
         */

        GRANT SELECT
        ON TABLE
            public.users,
            public.tenant_user_memberships,
            public.tenant_roles,
            public.role_permissions,
            public.permissions,
            public.aprm_tenant_context_secrets
        TO aprm_rls_validator;

        GRANT UPDATE (
            role_code,
            updated_at
        )
        ON TABLE public.tenant_user_memberships
        TO aprm_rls_validator;

        /*
         * 4. Restrict context validator execution.
         */

        REVOKE ALL
        ON FUNCTION public.aprm_is_valid_tenant_context()
        FROM PUBLIC;

        GRANT EXECUTE
        ON FUNCTION public.aprm_is_valid_tenant_context()
        TO risk_raymand;

        /*
         * 5. Ensure context validator ownership.
         */

        ALTER FUNCTION public.aprm_is_valid_tenant_context()
        OWNER TO aprm_rls_validator;

        /*
         * 6. Create secure tenant role assignment function.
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
        SET search_path = pg_catalog, pg_temp
        AS $function$

        DECLARE

            v_context_tenant uuid;
            v_context_user uuid;

            v_actor_user_id uuid;
            v_actor_role_code text;
            v_actor_role_id uuid;

            v_target_user_id uuid;
            v_previous_role_code text;

            v_target_role_id uuid;

            v_actor_has_user_manage boolean;
            v_actor_has_role_assign_permissions boolean;

            v_target_has_user_manage boolean;
            v_target_has_role_assign_permissions boolean;

            v_other_user_manage_admin_exists boolean;
            v_other_permission_admin_exists boolean;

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

            IF p_target_role_code = 'OWNER'
            THEN
                RAISE EXCEPTION
                    'OWNER role cannot be assigned through this function'
                    USING ERRCODE = '42501';
            END IF;

            /*
             * 2. Validate signed tenant context.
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
                    pg_catalog.current_setting(
                        'app.tenant_id',
                        TRUE
                    ),
                    ''
                )::uuid;

            v_context_user :=
                NULLIF(
                    pg_catalog.current_setting(
                        'app.user_id',
                        TRUE
                    ),
                    ''
                )::uuid;

            IF v_context_tenant IS NULL
               OR v_context_user IS NULL
            THEN
                RAISE EXCEPTION
                    'Tenant context variables are missing'
                    USING ERRCODE = '42501';
            END IF;

            IF v_context_tenant <> p_tenant_id
            THEN
                RAISE EXCEPTION
                    'Tenant context does not match requested tenant'
                    USING ERRCODE = '42501';
            END IF;

            /*
             * 3. Serialize tenant RBAC operations.
             *
             * Migration 31 and Migration 34 must use
             * this exact advisory lock key.
             */

            PERFORM pg_catalog.pg_advisory_xact_lock(
                pg_catalog.hashtextextended(
                    p_tenant_id::text,
                    0
                )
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
              AND membership.user_id = v_context_user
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
             * 7. Resolve actor permissions.
             */

            SELECT
                COALESCE(
                    pg_catalog.bool_or(
                        p.code = 'user.manage'
                    ),
                    FALSE
                ),
                COALESCE(
                    pg_catalog.bool_or(
                        p.code = 'role.assign_permissions'
                    ),
                    FALSE
                )
            INTO
                v_actor_has_user_manage,
                v_actor_has_role_assign_permissions
            FROM public.role_permissions AS rp
            INNER JOIN public.permissions AS p
                ON p.id = rp.permission_id
            WHERE rp.tenant_id = p_tenant_id
              AND rp.role_id = v_actor_role_id;

            IF NOT v_actor_has_user_manage
            THEN
                RAISE EXCEPTION
                    'Actor lacks user.manage permission'
                    USING ERRCODE = '42501';
            END IF;

            IF NOT v_actor_has_role_assign_permissions
            THEN
                RAISE EXCEPTION
                    'Actor lacks role.assign_permissions permission'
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
             * 10. Protect OWNER membership.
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
             * 12. Resolve active target role.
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
             * 14. Determine whether target currently
             *     has user.manage.
             */

            SELECT EXISTS (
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
            INTO v_target_has_user_manage;

            /*
             * 15. Determine whether target currently
             *     has role.assign_permissions.
             */

            SELECT EXISTS (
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
                  AND old_p.code = 'role.assign_permissions'
            )
            INTO v_target_has_role_assign_permissions;

            /*
             * 16. Protect the last active user.manage holder.
             */

            IF v_target_has_user_manage
               AND NOT EXISTS (
                    SELECT 1
                    FROM public.role_permissions AS new_rp
                    INNER JOIN public.permissions AS new_p
                        ON new_p.id = new_rp.permission_id
                    WHERE new_rp.tenant_id = p_tenant_id
                      AND new_rp.role_id = v_target_role_id
                      AND new_p.code = 'user.manage'
               )
            THEN

                SELECT EXISTS (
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
                INTO v_other_user_manage_admin_exists;

                IF NOT v_other_user_manage_admin_exists
                THEN
                    RAISE EXCEPTION
                        'Cannot remove the last active tenant user.manage administrator'
                        USING ERRCODE = '42501';
                END IF;

            END IF;

            /*
             * 17. Protect the last active
             *     role.assign_permissions holder.
             */

            IF v_target_has_role_assign_permissions
               AND NOT EXISTS (
                    SELECT 1
                    FROM public.role_permissions AS new_rp
                    INNER JOIN public.permissions AS new_p
                        ON new_p.id = new_rp.permission_id
                    WHERE new_rp.tenant_id = p_tenant_id
                      AND new_rp.role_id = v_target_role_id
                      AND new_p.code = 'role.assign_permissions'
               )
            THEN

                SELECT EXISTS (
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
                      AND other_p.code = 'role.assign_permissions'
                )
                INTO v_other_permission_admin_exists;

                IF NOT v_other_permission_admin_exists
                THEN
                    RAISE EXCEPTION
                        'Cannot remove the last active tenant role.assign_permissions administrator'
                        USING ERRCODE = '42501';
                END IF;

            END IF;

            /*
             * 18. Update membership role.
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
             * 19. Return structured result.
             */

            RETURN jsonb_build_object(
                'membership_id',
                p_target_membership_id,
                'user_id',
                v_target_user_id,
                'previous_role_code',
                v_previous_role_code,
                'new_role_code',
                p_target_role_code
            );

        END;

        $function$;

        /*
         * 20. Assign secure function ownership.
         */

        ALTER FUNCTION public.aprm_assign_tenant_role(
            uuid,
            uuid,
            uuid,
            text
        )
        OWNER TO aprm_rls_validator;

        /*
         * 21. Restrict function execution.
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
        TO risk_raymand;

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
        FROM risk_raymand;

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

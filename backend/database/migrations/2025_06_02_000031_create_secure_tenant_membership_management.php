
<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    public function up(): void
    {
        DB::unprepared(<<<'SQL'

        /*
         * 1. Security preflight
         */

        DO $$
        DECLARE
            v_app_role_oid oid;
            v_validator_role_oid oid;
        BEGIN
            SELECT oid
            INTO v_app_role_oid
            FROM pg_roles
            WHERE rolname = 'risk_raymand'
              AND rolcanlogin = TRUE
              AND rolsuper = FALSE
              AND rolbypassrls = FALSE;

            IF v_app_role_oid IS NULL THEN
                RAISE EXCEPTION
                    'Invalid risk_raymand role configuration';
            END IF;

            SELECT oid
            INTO v_validator_role_oid
            FROM pg_roles
            WHERE rolname = 'aprm_rls_validator'
              AND rolcanlogin = FALSE
              AND rolbypassrls = TRUE
              AND rolsuper = FALSE;

            IF v_validator_role_oid IS NULL THEN
                RAISE EXCEPTION
                    'Invalid aprm_rls_validator configuration';
            END IF;

            /*
             * Prevent direct or indirect membership
             * in the privileged validator role.
             */

            IF EXISTS (
                WITH RECURSIVE reachable_roles(role_oid) AS (
                    SELECT m.roleid
                    FROM pg_auth_members m
                    WHERE m.member = v_app_role_oid

                    UNION

                    SELECT m.roleid
                    FROM pg_auth_members m
                    JOIN reachable_roles r
                      ON m.member = r.role_oid
                )
                SELECT 1
                FROM reachable_roles
                WHERE role_oid = v_validator_role_oid
            ) THEN
                RAISE EXCEPTION
                    'risk_raymand must not inherit aprm_rls_validator privileges';
            END IF;

            IF to_regprocedure(
                'public.aprm_is_valid_tenant_context()'
            ) IS NULL THEN
                RAISE EXCEPTION
                    'Tenant context validator is missing';
            END IF;

            IF to_regprocedure(
                'public.aprm_manage_tenant_membership(uuid,uuid,uuid,uuid,text,text,timestamptz)'
            ) IS NOT NULL THEN
                RAISE EXCEPTION
                    'Membership management function already exists';
            END IF;

            /*
             * Correct secret table name:
             * Migration 28 creates aprm_tenant_context_secrets.
             */

            IF to_regclass(
                'public.tenant_user_memberships'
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
            OR to_regclass(
                'public.aprm_tenant_context_secrets'
            ) IS NULL
            THEN
                RAISE EXCEPTION
                    'One or more required security tables are missing';
            END IF;

            /*
             * Required permission catalog entries.
             */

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

        END;
        $$;


        /*
         * 2. Minimum schema privileges
         */

        GRANT USAGE ON SCHEMA public
        TO aprm_rls_validator, risk_raymand;

        GRANT EXECUTE
        ON FUNCTION public.aprm_is_valid_tenant_context()
        TO aprm_rls_validator;

        GRANT SELECT ON TABLE
            public.users,
            public.tenant_user_memberships,
            public.tenant_roles,
            public.role_permissions,
            public.permissions,
            public.aprm_tenant_context_secrets
        TO aprm_rls_validator;

        GRANT INSERT (
            id,
            tenant_id,
            user_id,
            role_code,
            status,
            invited_by,
            invited_at,
            expires_at,
            created_at,
            updated_at
        )
        ON public.tenant_user_memberships
        TO aprm_rls_validator;

        GRANT UPDATE (
            status,
            joined_at,
            suspended_at,
            revoked_at,
            updated_at
        )
        ON public.tenant_user_memberships
        TO aprm_rls_validator;


        /*
         * 3. Membership management function
         */

        CREATE FUNCTION public.aprm_manage_tenant_membership(
            p_tenant_id uuid,
            p_actor_membership_id uuid,
            p_target_membership_id uuid,
            p_target_user_id uuid,
            p_action text,
            p_role_code text,
            p_expires_at timestamptz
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
            v_target_role_code text;
            v_target_role_id uuid;
            v_target_role_active boolean;

            v_membership_id uuid;

            v_previous_status text;
            v_new_status text;

            v_actor_has_user_manage boolean;
            v_actor_has_role_admin boolean;

            v_target_has_protected_permission boolean;
            v_protected_permission text;

        BEGIN

            /*
             * 3.1. Parameter validation
             */

            IF p_tenant_id IS NULL
               OR p_actor_membership_id IS NULL
               OR p_action IS NULL
            THEN
                RAISE EXCEPTION
                    'Required parameters are missing'
                    USING ERRCODE = '22004';
            END IF;

            IF p_action NOT IN (
                'INVITE',
                'ACTIVATE',
                'SUSPEND',
                'REVOKE'
            ) THEN
                RAISE EXCEPTION
                    'Unsupported membership action'
                    USING ERRCODE = '22023';
            END IF;


            /*
             * 3.2. Validate signed tenant context
             */

            IF public.aprm_is_valid_tenant_context()
               IS DISTINCT FROM TRUE
            THEN
                RAISE EXCEPTION
                    'Invalid tenant context'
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
                    'Tenant context is incomplete'
                    USING ERRCODE = '42501';
            END IF;

            IF v_context_tenant <> p_tenant_id THEN
                RAISE EXCEPTION
                    'Tenant context mismatch'
                    USING ERRCODE = '42501';
            END IF;


            /*
             * 3.3. Serialize all tenant RBAC operations.
             *
             * Must match Migration 30:
             * hashtextextended(tenant_id::text, 0)
             */

            PERFORM pg_catalog.pg_advisory_xact_lock(
                pg_catalog.hashtextextended(
                    p_tenant_id::text,
                    0
                )
            );


            /*
             * 3.4. Validate actor membership
             */

            SELECT
                m.user_id,
                m.role_code
            INTO
                v_actor_user_id,
                v_actor_role_code
            FROM public.tenant_user_memberships AS m
            WHERE m.id = p_actor_membership_id
              AND m.tenant_id = p_tenant_id
              AND m.user_id = v_context_user
              AND m.status = 'ACTIVE'
              AND (
                  m.expires_at IS NULL
                  OR m.expires_at > CURRENT_TIMESTAMP
              )
            FOR UPDATE;

            IF NOT FOUND THEN
                RAISE EXCEPTION
                    'Actor membership is invalid'
                    USING ERRCODE = '42501';
            END IF;


            /*
             * 3.5. Validate actor account
             */

            IF NOT EXISTS (
                SELECT 1
                FROM public.users AS u
                WHERE u.id = v_actor_user_id
                  AND u.is_active = TRUE
            ) THEN
                RAISE EXCEPTION
                    'Actor account is inactive'
                    USING ERRCODE = '42501';
            END IF;


            /*
             * 3.6. Resolve actor role
             */

            SELECT r.id
            INTO v_actor_role_id
            FROM public.tenant_roles AS r
            WHERE r.tenant_id = p_tenant_id
              AND r.role_code = v_actor_role_code
              AND r.is_active = TRUE;

            IF NOT FOUND THEN
                RAISE EXCEPTION
                    'Actor role is inactive or missing'
                    USING ERRCODE = '42501';
            END IF;


            /*
             * 3.7. Resolve actor permissions
             */

            SELECT
                EXISTS (
                    SELECT 1
                    FROM public.role_permissions AS rp
                    JOIN public.permissions AS p
                      ON p.id = rp.permission_id
                    WHERE rp.tenant_id = p_tenant_id
                      AND rp.role_id = v_actor_role_id
                      AND p.code = 'user.manage'
                ),
                EXISTS (
                    SELECT 1
                    FROM public.role_permissions AS rp
                    JOIN public.permissions AS p
                      ON p.id = rp.permission_id
                    WHERE rp.tenant_id = p_tenant_id
                      AND rp.role_id = v_actor_role_id
                      AND p.code = 'role.assign_permissions'
                )
            INTO
                v_actor_has_user_manage,
                v_actor_has_role_admin;

            IF NOT v_actor_has_user_manage THEN
                RAISE EXCEPTION
                    'Actor lacks user.manage permission'
                    USING ERRCODE = '42501';
            END IF;


            /*
             * 3.8. INVITE
             */

            IF p_action = 'INVITE' THEN

                IF p_target_user_id IS NULL
                   OR p_target_membership_id IS NOT NULL
                   OR p_role_code IS NULL
                THEN
                    RAISE EXCEPTION
                        'Invalid invitation parameters'
                        USING ERRCODE = '22023';
                END IF;

                IF NOT v_actor_has_role_admin THEN
                    RAISE EXCEPTION
                        'Actor lacks role.assign_permissions permission'
                        USING ERRCODE = '42501';
                END IF;

                IF p_role_code !~ '^[A-Z][A-Z0-9_]{1,49}$'
                   OR p_role_code = 'OWNER'
                THEN
                    RAISE EXCEPTION
                        'Invalid invitation role'
                        USING ERRCODE = '22023';
                END IF;

                IF p_expires_at IS NOT NULL
                   AND p_expires_at <= CURRENT_TIMESTAMP
                THEN
                    RAISE EXCEPTION
                        'Invitation expiration must be in the future'
                        USING ERRCODE = '22023';
                END IF;

                IF p_target_user_id = v_actor_user_id THEN
                    RAISE EXCEPTION
                        'Cannot invite yourself'
                        USING ERRCODE = '42501';
                END IF;

                IF NOT EXISTS (
                    SELECT 1
                    FROM public.users AS u
                    WHERE u.id = p_target_user_id
                      AND u.is_active = TRUE
                ) THEN
                    RAISE EXCEPTION
                        'Target user does not exist or is inactive'
                        USING ERRCODE = '22023';
                END IF;


                /*
                 * Resolve active target role.
                 */

                SELECT r.id
                INTO v_target_role_id
                FROM public.tenant_roles AS r
                WHERE r.tenant_id = p_tenant_id
                  AND r.role_code = p_role_code
                  AND r.is_active = TRUE;

                IF NOT FOUND THEN
                    RAISE EXCEPTION
                        'Target role is inactive or missing'
                        USING ERRCODE = '22023';
                END IF;


                /*
                 * Prevent privilege escalation.
                 */

                IF EXISTS (
                    SELECT 1
                    FROM public.role_permissions AS target_rp
                    JOIN public.permissions AS target_p
                      ON target_p.id = target_rp.permission_id
                    WHERE target_rp.tenant_id = p_tenant_id
                      AND target_rp.role_id = v_target_role_id
                      AND NOT EXISTS (
                          SELECT 1
                          FROM public.role_permissions AS actor_rp
                          JOIN public.permissions AS actor_p
                            ON actor_p.id = actor_rp.permission_id
                          WHERE actor_rp.tenant_id = p_tenant_id
                            AND actor_rp.role_id = v_actor_role_id
                            AND actor_p.code = target_p.code
                      )
                ) THEN
                    RAISE EXCEPTION
                        'Actor cannot grant permissions they do not possess'
                        USING ERRCODE = '42501';
                END IF;


                /*
                 * One membership row per tenant/user.
                 */

                IF EXISTS (
                    SELECT 1
                    FROM public.tenant_user_memberships AS m
                    WHERE m.tenant_id = p_tenant_id
                      AND m.user_id = p_target_user_id
                ) THEN
                    RAISE EXCEPTION
                        'Membership already exists for this user and tenant'
                        USING ERRCODE = '23505';
                END IF;


                /*
                 * Create invitation.
                 */

                v_membership_id := pg_catalog.gen_random_uuid();

                INSERT INTO public.tenant_user_memberships (
                    id,
                    tenant_id,
                    user_id,
                    role_code,
                    status,
                    invited_by,
                    invited_at,
                    expires_at,
                    created_at,
                    updated_at
                )
                VALUES (
                    v_membership_id,
                    p_tenant_id,
                    p_target_user_id,
                    p_role_code,
                    'INVITED',
                    v_actor_user_id,
                    CURRENT_TIMESTAMP,
                    p_expires_at,
                    CURRENT_TIMESTAMP,
                    CURRENT_TIMESTAMP
                );

                RETURN jsonb_build_object(
                    'membership_id', v_membership_id,
                    'user_id', p_target_user_id,
                    'role_code', p_role_code,
                    'status', 'INVITED'
                );

            END IF;


            /*
             * 3.9. Validate non-invitation parameters
             */

            IF p_target_membership_id IS NULL
               OR p_target_user_id IS NOT NULL
               OR p_role_code IS NOT NULL
               OR p_expires_at IS NOT NULL
            THEN
                RAISE EXCEPTION
                    'Invalid membership operation parameters'
                    USING ERRCODE = '22023';
            END IF;


            /*
             * 3.10. Lock target membership
             */

            SELECT
                m.user_id,
                m.role_code,
                m.status
            INTO
                v_target_user_id,
                v_target_role_code,
                v_previous_status
            FROM public.tenant_user_memberships AS m
            WHERE m.id = p_target_membership_id
              AND m.tenant_id = p_tenant_id
            FOR UPDATE;

            IF NOT FOUND THEN
                RAISE EXCEPTION
                    'Target membership does not exist'
                    USING ERRCODE = 'P0002';
            END IF;

            IF v_target_user_id = v_actor_user_id THEN
                RAISE EXCEPTION
                    'Cannot manage your own membership'
                    USING ERRCODE = '42501';
            END IF;

            IF v_target_role_code = 'OWNER' THEN
                RAISE EXCEPTION
                    'OWNER membership cannot be managed here'
                    USING ERRCODE = '42501';
            END IF;


            /*
             * 3.11. Resolve target role.
             */

            SELECT
                r.id,
                r.is_active
            INTO
                v_target_role_id,
                v_target_role_active
            FROM public.tenant_roles AS r
            WHERE r.tenant_id = p_tenant_id
              AND r.role_code = v_target_role_code;

            IF NOT FOUND THEN
                RAISE EXCEPTION
                    'Target membership role does not exist'
                    USING ERRCODE = '42501';
            END IF;


            /*
             * 3.12. Validate state transitions.
             */

            CASE p_action

                WHEN 'ACTIVATE' THEN

                    IF v_previous_status <> 'INVITED' THEN
                        RAISE EXCEPTION
                            'Only invited memberships can be activated'
                            USING ERRCODE = '22023';
                    END IF;

                    IF NOT v_actor_has_role_admin THEN
                        RAISE EXCEPTION
                            'Actor lacks role.assign_permissions permission'
                            USING ERRCODE = '42501';
                    END IF;

                    IF NOT v_target_role_active THEN
                        RAISE EXCEPTION
                            'Target role is inactive'
                            USING ERRCODE = '42501';
                    END IF;

                    IF EXISTS (
                        SELECT 1
                        FROM public.tenant_user_memberships AS m
                        WHERE m.id = p_target_membership_id
                          AND m.expires_at IS NOT NULL
                          AND m.expires_at <= CURRENT_TIMESTAMP
                    ) THEN
                        RAISE EXCEPTION
                            'Invitation has expired'
                            USING ERRCODE = '22023';
                    END IF;

                    IF NOT EXISTS (
                        SELECT 1
                        FROM public.users AS u
                        WHERE u.id = v_target_user_id
                          AND u.is_active = TRUE
                    ) THEN
                        RAISE EXCEPTION
                            'Target user is inactive'
                            USING ERRCODE = '42501';
                    END IF;


                    /*
                     * Recheck target role permissions at activation.
                     */

                    IF EXISTS (
                        SELECT 1
                        FROM public.role_permissions AS target_rp
                        JOIN public.permissions AS target_p
                          ON target_p.id = target_rp.permission_id
                        WHERE target_rp.tenant_id = p_tenant_id
                          AND target_rp.role_id = v_target_role_id
                          AND NOT EXISTS (
                              SELECT 1
                              FROM public.role_permissions AS actor_rp
                              JOIN public.permissions AS actor_p
                                ON actor_p.id = actor_rp.permission_id
                              WHERE actor_rp.tenant_id = p_tenant_id
                                AND actor_rp.role_id = v_actor_role_id
                                AND actor_p.code = target_p.code
                          )
                    ) THEN
                        RAISE EXCEPTION
                            'Actor cannot activate a role with privileges they do not possess'
                            USING ERRCODE = '42501';
                    END IF;

                    v_new_status := 'ACTIVE';


                WHEN 'SUSPEND' THEN

                    IF v_previous_status <> 'ACTIVE' THEN
                        RAISE EXCEPTION
                            'Only active memberships can be suspended'
                            USING ERRCODE = '22023';
                    END IF;

                    v_new_status := 'SUSPENDED';


                WHEN 'REVOKE' THEN

                    IF v_previous_status NOT IN (
                        'INVITED',
                        'ACTIVE',
                        'SUSPENDED'
                    ) THEN
                        RAISE EXCEPTION
                            'Membership cannot be revoked from its current state'
                            USING ERRCODE = '22023';
                    END IF;

                    v_new_status := 'REVOKED';

            END CASE;


            /*
             * 3.13. Protect the last active holder of
             * critical administrative permissions.
             *
             * Both permissions are protected independently:
             * - user.manage
             * - role.assign_permissions
             */

            IF v_previous_status = 'ACTIVE'
               AND p_action IN ('SUSPEND', 'REVOKE')
               AND v_target_role_active
            THEN

                FOREACH v_protected_permission IN ARRAY ARRAY[
                    'user.manage',
                    'role.assign_permissions'
                ]
                LOOP

                    SELECT EXISTS (
                        SELECT 1
                        FROM public.role_permissions AS rp
                        JOIN public.permissions AS p
                          ON p.id = rp.permission_id
                        WHERE rp.tenant_id = p_tenant_id
                          AND rp.role_id = v_target_role_id
                          AND p.code = v_protected_permission
                    )
                    INTO v_target_has_protected_permission;


                    IF v_target_has_protected_permission
                       AND NOT EXISTS (
                            SELECT 1
                            FROM public.tenant_user_memberships AS other_m
                            JOIN public.users AS other_u
                              ON other_u.id = other_m.user_id
                            JOIN public.tenant_roles AS other_r
                              ON other_r.tenant_id = other_m.tenant_id
                             AND other_r.role_code = other_m.role_code
                            JOIN public.role_permissions AS other_rp
                              ON other_rp.tenant_id = other_r.tenant_id
                             AND other_rp.role_id = other_r.id
                            JOIN public.permissions AS other_p
                              ON other_p.id = other_rp.permission_id
                            WHERE other_m.tenant_id = p_tenant_id
                              AND other_m.id <> p_target_membership_id
                              AND other_m.status = 'ACTIVE'
                              AND (
                                  other_m.expires_at IS NULL
                                  OR other_m.expires_at > CURRENT_TIMESTAMP
                              )
                              AND other_u.is_active = TRUE
                              AND other_r.is_active = TRUE
                              AND other_p.code = v_protected_permission
                       )
                    THEN
                        RAISE EXCEPTION
                            'Cannot remove the last active holder of permission: %',
                            v_protected_permission
                            USING ERRCODE = '42501';
                    END IF;

                END LOOP;

            END IF;


            /*
             * 3.14. Apply membership state transition.
             */

            UPDATE public.tenant_user_memberships
            SET
                status = v_new_status,

                joined_at = CASE
                    WHEN p_action = 'ACTIVATE'
                    THEN CURRENT_TIMESTAMP
                    ELSE joined_at
                END,

                suspended_at = CASE
                    WHEN p_action = 'SUSPEND'
                    THEN CURRENT_TIMESTAMP
                    ELSE suspended_at
                END,

                revoked_at = CASE
                    WHEN p_action = 'REVOKE'
                    THEN CURRENT_TIMESTAMP
                    ELSE revoked_at
                END,

                updated_at = CURRENT_TIMESTAMP

            WHERE id = p_target_membership_id
              AND tenant_id = p_tenant_id;

            IF NOT FOUND THEN
                RAISE EXCEPTION
                    'Membership state update failed'
                    USING ERRCODE = '40001';
            END IF;


            /*
             * 3.15. Return operation result.
             */

            RETURN jsonb_build_object(
                'membership_id', p_target_membership_id,
                'user_id', v_target_user_id,
                'previous_status', v_previous_status,
                'new_status', v_new_status,
                'action', p_action
            );

        END;

        $function$;


        /*
         * 4. Function ownership and execution privileges.
         */

        ALTER FUNCTION public.aprm_manage_tenant_membership(
            uuid,
            uuid,
            uuid,
            uuid,
            text,
            text,
            timestamptz
        )
        OWNER TO aprm_rls_validator;


        REVOKE ALL
        ON FUNCTION public.aprm_manage_tenant_membership(
            uuid,
            uuid,
            uuid,
            uuid,
            text,
            text,
            timestamptz
        )
        FROM PUBLIC;


        GRANT EXECUTE
        ON FUNCTION public.aprm_manage_tenant_membership(
            uuid,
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
        ON FUNCTION public.aprm_manage_tenant_membership(
            uuid,
            uuid,
            uuid,
            uuid,
            text,
            text,
            timestamptz
        )
        FROM PUBLIC;

        REVOKE EXECUTE
        ON FUNCTION public.aprm_manage_tenant_membership(
            uuid,
            uuid,
            uuid,
            uuid,
            text,
            text,
            timestamptz
        )
        FROM risk_raymand;

        DROP FUNCTION IF EXISTS
        public.aprm_manage_tenant_membership(
            uuid,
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

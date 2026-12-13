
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
         * - Migration 28: signed tenant context.
         * - Migration 30: secure role assignment.
         * - PostgreSQL 15+.
         * - risk_raymand: application database role.
         * - aprm_rls_validator: NOLOGIN, BYPASSRLS, NOSUPERUSER.
         */

        DO $$
        BEGIN

            IF NOT EXISTS (
                SELECT 1
                FROM pg_roles
                WHERE rolname = 'risk_raymand'
            ) THEN
                RAISE EXCEPTION
                    'Database role risk_raymand does not exist';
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
                    'Invalid aprm_rls_validator role configuration';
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

        END;
        $$;


        /*
         * Minimum privileges for the function owner.
         */

        GRANT USAGE ON SCHEMA public
        TO aprm_rls_validator, risk_raymand;


        GRANT SELECT
        ON TABLE
            public.users,
            public.tenant_user_memberships,
            public.tenant_roles,
            public.role_permissions,
            public.permissions,
            public.aprm_context_secrets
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
        ON TABLE public.tenant_user_memberships
        TO aprm_rls_validator;


        GRANT UPDATE (
            status,
            invited_at,
            joined_at,
            suspended_at,
            revoked_at,
            updated_at
        )
        ON TABLE public.tenant_user_memberships
        TO aprm_rls_validator;


        /*
         * Secure membership lifecycle management.
         *
         * Actions:
         * INVITE
         * ACTIVATE
         * SUSPEND
         * REVOKE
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
        SET search_path = pg_catalog, public
        AS $function$

        DECLARE

            v_context_tenant text;
            v_context_user text;

            v_actor_user_id uuid;
            v_actor_role_code text;
            v_actor_role_id uuid;

            v_target_user_id uuid;
            v_target_role_code text;
            v_target_role_id uuid;

            v_membership_id uuid;
            v_previous_status text;
            v_new_status text;

        BEGIN

            /*
             * 1. Validate required parameters.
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
            )
            THEN
                RAISE EXCEPTION
                    'Unsupported membership action'
                    USING ERRCODE = '22023';
            END IF;


            /*
             * 2. Validate signed tenant context.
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
                    'Tenant context is incomplete'
                    USING ERRCODE = '42501';
            END IF;


            IF v_context_tenant::uuid <> p_tenant_id
            THEN
                RAISE EXCEPTION
                    'Tenant context mismatch'
                    USING ERRCODE = '42501';
            END IF;


            /*
             * 3. Serialize tenant RBAC operations.
             */

            PERFORM pg_advisory_xact_lock(
                hashtextextended(p_tenant_id::text, 0)
            );


            /*
             * 4. Validate actor membership.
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
              AND m.user_id = v_context_user::uuid
              AND m.status = 'ACTIVE'
              AND (
                    m.expires_at IS NULL
                    OR m.expires_at > CURRENT_TIMESTAMP
              )

            FOR UPDATE;


            IF NOT FOUND
            THEN
                RAISE EXCEPTION
                    'Actor membership is invalid'
                    USING ERRCODE = '42501';
            END IF;


            IF NOT EXISTS (
                SELECT 1
                FROM public.users AS u
                WHERE u.id = v_actor_user_id
                  AND u.is_active = TRUE
            )
            THEN
                RAISE EXCEPTION
                    'Actor account is inactive'
                    USING ERRCODE = '42501';
            END IF;


            /*
             * 5. Resolve actor role.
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
                    'Actor role is inactive'
                    USING ERRCODE = '42501';
            END IF;


            /*
             * 6. Check user.manage permission.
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
             * 7. INVITE
             */

            IF p_action = 'INVITE'
            THEN

                IF p_target_user_id IS NULL
                   OR p_target_membership_id IS NOT NULL
                   OR p_role_code IS NULL
                THEN
                    RAISE EXCEPTION
                        'Invalid invitation parameters'
                        USING ERRCODE = '22023';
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


                IF NOT EXISTS (
                    SELECT 1
                    FROM public.users AS u
                    WHERE u.id = p_target_user_id
                      AND u.is_active = TRUE
                )
                THEN
                    RAISE EXCEPTION
                        'Target user does not exist or is inactive'
                        USING ERRCODE = '22023';
                END IF;


                IF p_target_user_id = v_actor_user_id
                THEN
                    RAISE EXCEPTION
                        'Cannot invite yourself'
                        USING ERRCODE = '42501';
                END IF;


                SELECT r.id

                INTO v_target_role_id

                FROM public.tenant_roles AS r

                WHERE r.tenant_id = p_tenant_id
                  AND r.role_code = p_role_code
                  AND r.is_active = TRUE;


                IF NOT FOUND
                THEN
                    RAISE EXCEPTION
                        'Target role does not exist or is inactive'
                        USING ERRCODE = '22023';
                END IF;


                /*
                 * Prevent privilege escalation.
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
                        'Actor cannot grant permissions they do not possess'
                        USING ERRCODE = '42501';
                END IF;


                /*
                 * Existing membership cannot be bypassed.
                 * A revoked membership requires a separate
                 * controlled reactivation workflow.
                 */

                IF EXISTS (
                    SELECT 1
                    FROM public.tenant_user_memberships AS m
                    WHERE m.tenant_id = p_tenant_id
                      AND m.user_id = p_target_user_id
                )
                THEN
                    RAISE EXCEPTION
                        'Membership already exists for this user and tenant'
                        USING ERRCODE = '23505';
                END IF;


                v_membership_id := gen_random_uuid();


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
             * 8. Validate target membership for
             *    ACTIVATE, SUSPEND and REVOKE.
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


            IF NOT FOUND
            THEN
                RAISE EXCEPTION
                    'Target membership does not exist'
                    USING ERRCODE = 'P0002';
            END IF;


            IF v_target_user_id = v_actor_user_id
            THEN
                RAISE EXCEPTION
                    'Cannot manage your own membership'
                    USING ERRCODE = '42501';
            END IF;


            /*
             * 9. Validate target user.
             */

            IF NOT EXISTS (
                SELECT 1
                FROM public.users AS u
                WHERE u.id = v_target_user_id
                  AND u.is_active = TRUE
            )
            THEN
                RAISE EXCEPTION
                    'Target user is inactive'
                    USING ERRCODE = '42501';
            END IF;


            /*
             * 10. Protect OWNER membership.
             */

            IF v_target_role_code = 'OWNER'
            THEN
                RAISE EXCEPTION
                    'OWNER membership cannot be managed here'
                    USING ERRCODE = '42501';
            END IF;


            /*
             * 11. Validate state transitions.
             */

            CASE p_action

                WHEN 'ACTIVATE' THEN

                    IF v_previous_status <> 'INVITED'
                    THEN
                        RAISE EXCEPTION
                            'Only invited memberships can be activated'
                            USING ERRCODE = '22023';
                    END IF;

                    IF EXISTS (
                        SELECT 1
                        FROM public.tenant_user_memberships AS m
                        WHERE m.id = p_target_membership_id
                          AND m.expires_at IS NOT NULL
                          AND m.expires_at <= CURRENT_TIMESTAMP
                    )
                    THEN
                        RAISE EXCEPTION
                            'Invitation has expired'
                            USING ERRCODE = '22023';
                    END IF;

                    v_new_status := 'ACTIVE';


                WHEN 'SUSPEND' THEN

                    IF v_previous_status <> 'ACTIVE'
                    THEN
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
                    )
                    THEN
                        RAISE EXCEPTION
                            'Membership cannot be revoked from its current state'
                            USING ERRCODE = '22023';
                    END IF;

                    v_new_status := 'REVOKED';

            END CASE;


            /*
             * 12. Resolve target role for administrator
             *     protection.
             */

            SELECT r.id

            INTO v_target_role_id

            FROM public.tenant_roles AS r

            WHERE r.tenant_id = p_tenant_id
              AND r.role_code = v_target_role_code
              AND r.is_active = TRUE;


            /*
             * 13. Protect last active administrator.
             *
             * This applies when suspending or revoking
             * an active user.manage membership.
             */

            IF v_previous_status = 'ACTIVE'
               AND p_action IN ('SUSPEND', 'REVOKE')
               AND v_target_role_id IS NOT NULL

               AND EXISTS (

                    SELECT 1

                    FROM public.role_permissions AS rp

                    INNER JOIN public.permissions AS p
                        ON p.id = rp.permission_id

                    WHERE rp.tenant_id = p_tenant_id
                      AND rp.role_id = v_target_role_id
                      AND p.code = 'user.manage'

               )

               AND NOT EXISTS (

                    SELECT 1

                    FROM public.tenant_user_memberships AS other_m

                    INNER JOIN public.users AS other_u
                        ON other_u.id = other_m.user_id

                    INNER JOIN public.tenant_roles AS other_r
                        ON other_r.tenant_id = other_m.tenant_id
                       AND other_r.role_code = other_m.role_code

                    INNER JOIN public.role_permissions AS other_rp
                        ON other_rp.tenant_id = other_r.tenant_id
                       AND other_rp.role_id = other_r.id

                    INNER JOIN public.permissions AS other_p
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
                      AND other_p.code = 'user.manage'

               )

            THEN
                RAISE EXCEPTION
                    'Cannot suspend or revoke the last active administrator'
                    USING ERRCODE = '42501';
            END IF;


            /*
             * 14. Apply membership state transition.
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


            IF NOT FOUND
            THEN
                RAISE EXCEPTION
                    'Membership state update failed'
                    USING ERRCODE = '40001';
            END IF;


            /*
             * 15. Return operation result.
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
         * 16. Set secure function owner.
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


        /*
         * 17. Restrict execution.
         */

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

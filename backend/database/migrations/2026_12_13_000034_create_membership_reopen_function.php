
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
                    'Invalid risk_raymand role configuration';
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
                    'Invalid aprm_rls_validator configuration';
            END IF;


            /*
             * Prevent direct or indirect validator membership.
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
                    'risk_raymand must not have direct or indirect validator membership';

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
            OR to_regclass(
                'public.aprm_context_secrets'
            ) IS NULL
            THEN
                RAISE EXCEPTION
                    'One or more required tables are missing';
            END IF;


            /*
             * Required user status column.
             */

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


            /*
             * Required membership columns.
             */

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
                      'invited_by',
                      'invited_at',
                      'expires_at',
                      'joined_at',
                      'suspended_at',
                      'revoked_at',
                      'updated_at'
                  )
            ) <> 12 THEN

                RAISE EXCEPTION
                    'Required membership columns are missing';

            END IF;


            IF to_regprocedure(
                'public.aprm_reopen_tenant_membership(uuid,uuid,uuid,text,text,timestamptz)'
            ) IS NOT NULL THEN

                RAISE EXCEPTION
                    'Membership reopen function already exists';

            END IF;


            /*
             * Verify active membership event trigger.
             */

            IF NOT EXISTS (

                SELECT 1

                FROM pg_trigger t

                JOIN pg_class c
                    ON c.oid = t.tgrelid

                JOIN pg_namespace n
                    ON n.oid = c.relnamespace

                JOIN pg_proc p
                    ON p.oid = t.tgfoid

                JOIN pg_namespace pn
                    ON pn.oid = p.pronamespace

                WHERE n.nspname = 'public'
                  AND c.relname = 'tenant_user_memberships'

                  AND pn.nspname = 'public'
                  AND p.proname = 'aprm_record_membership_event'

                  AND NOT t.tgisinternal
                  AND t.tgenabled IN ('O', 'A')

                  AND (t.tgtype & 1) = 1
                  AND (t.tgtype & 4) = 4
                  AND (t.tgtype & 16) = 16

            ) THEN

                RAISE EXCEPTION
                    'Active INSERT/UPDATE membership event trigger is missing';

            END IF;

        END;
        $$;


        /*
         * 2. Minimum function-owner privileges.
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
            public.permissions,
            public.aprm_context_secrets
        TO aprm_rls_validator;


        GRANT UPDATE (
            status,
            role_code,
            invited_by,
            invited_at,
            expires_at,
            joined_at,
            suspended_at,
            revoked_at,
            updated_at
        )
        ON TABLE public.tenant_user_memberships
        TO aprm_rls_validator;


        GRANT INSERT
        ON TABLE public.tenant_membership_events
        TO aprm_rls_validator;


        /*
         * 3. Secure membership reopening function.
         */

        CREATE FUNCTION public.aprm_reopen_tenant_membership(
            p_tenant_id uuid,
            p_actor_membership_id uuid,
            p_target_membership_id uuid,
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

            v_previous_role_code text;
            v_previous_status text;

            v_actor_has_user_manage boolean;
            v_actor_has_role_assign_permissions boolean;

            v_invited_at timestamptz;

        BEGIN

            /*
             * 1. Validate parameters.
             */

            IF p_tenant_id IS NULL
               OR p_actor_membership_id IS NULL
               OR p_target_membership_id IS NULL
               OR p_action IS NULL
            THEN
                RAISE EXCEPTION
                    'Required parameters are missing'
                    USING ERRCODE = '22004';
            END IF;


            IF p_action NOT IN (
                'REINVITE',
                'REACTIVATE'
            )
            THEN
                RAISE EXCEPTION
                    'Unsupported membership reopening action'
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
               OR v_context_tenant <> p_tenant_id
            THEN
                RAISE EXCEPTION
                    'Tenant context mismatch'
                    USING ERRCODE = '42501';
            END IF;


            /*
             * 3. Serialize tenant RBAC operations.
             */

            PERFORM pg_catalog.pg_advisory_xact_lock(
                pg_catalog.hashtextextended(
                    p_tenant_id::text,
                    0
                )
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
             * 5. Resolve actor role.
             */

            SELECT r.id

            INTO v_actor_role_id

            FROM public.tenant_roles AS r

            WHERE r.tenant_id = p_tenant_id
              AND r.role_code = v_actor_role_code
              AND r.is_active = TRUE;


            IF NOT FOUND THEN
                RAISE EXCEPTION
                    'Actor role is inactive'
                    USING ERRCODE = '42501';
            END IF;


            /*
             * 6. Validate actor permissions.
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


            IF NOT v_actor_has_user_manage THEN
                RAISE EXCEPTION
                    'Actor lacks user.manage permission'
                    USING ERRCODE = '42501';
            END IF;


            /*
             * 7. Lock target membership.
             */

            SELECT
                m.user_id,
                m.role_code,
                m.status

            INTO
                v_target_user_id,
                v_previous_role_code,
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
                    'Cannot reopen your own membership'
                    USING ERRCODE = '42501';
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


            IF v_previous_role_code = 'OWNER' THEN
                RAISE EXCEPTION
                    'OWNER membership cannot be reopened here'
                    USING ERRCODE = '42501';
            END IF;


            /*
             * 8. Resolve target role.
             */

            IF p_action = 'REINVITE' THEN

                IF p_role_code IS NULL
                   OR p_role_code !~ '^[A-Z][A-Z0-9_]{1,49}$'
                   OR p_role_code = 'OWNER'
                THEN
                    RAISE EXCEPTION
                        'Invalid reinvitation role'
                        USING ERRCODE = '22023';
                END IF;


                IF p_expires_at IS NULL
                   OR p_expires_at <= CURRENT_TIMESTAMP
                THEN
                    RAISE EXCEPTION
                        'Reinvitation expiration must be in the future'
                        USING ERRCODE = '22023';
                END IF;


                v_target_role_code := p_role_code;

            ELSE

                IF p_role_code IS NOT NULL
                   OR p_expires_at IS NOT NULL
                THEN
                    RAISE EXCEPTION
                        'Invalid reactivation parameters'
                        USING ERRCODE = '22023';
                END IF;


                v_target_role_code := v_previous_role_code;

            END IF;


            SELECT r.id

            INTO v_target_role_id

            FROM public.tenant_roles AS r

            WHERE r.tenant_id = p_tenant_id
              AND r.role_code = v_target_role_code
              AND r.is_active = TRUE;


            IF NOT FOUND THEN
                RAISE EXCEPTION
                    'Target role is inactive or missing'
                    USING ERRCODE = '22023';
            END IF;


            /*
             * 9. Require role assignment permission
             *    when the role actually changes.
             */

            IF p_action = 'REINVITE'
               AND v_previous_role_code
                   IS DISTINCT FROM v_target_role_code
               AND NOT v_actor_has_role_assign_permissions
            THEN
                RAISE EXCEPTION
                    'Actor lacks role.assign_permissions permission'
                    USING ERRCODE = '42501';
            END IF;


            /*
             * 10. Prevent privilege escalation.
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

            ) THEN

                RAISE EXCEPTION
                    'Actor cannot grant permissions they do not possess'
                    USING ERRCODE = '42501';

            END IF;


            /*
             * 11. REINVITE.
             */

            IF p_action = 'REINVITE' THEN

                IF v_previous_status = 'REVOKED' THEN
                    NULL;

                ELSIF v_previous_status = 'INVITED' THEN

                    IF NOT EXISTS (
                        SELECT 1
                        FROM public.tenant_user_memberships AS m
                        WHERE m.id = p_target_membership_id
                          AND m.tenant_id = p_tenant_id
                          AND m.expires_at IS NOT NULL
                          AND m.expires_at <= CURRENT_TIMESTAMP
                    ) THEN
                        RAISE EXCEPTION
                            'Invitation has not expired'
                            USING ERRCODE = '22023';
                    END IF;

                ELSE

                    RAISE EXCEPTION
                        'Only revoked or expired invitations can be reinvited'
                        USING ERRCODE = '22023';

                END IF;


                v_invited_at := CURRENT_TIMESTAMP;


                UPDATE public.tenant_user_memberships

                SET
                    role_code = v_target_role_code,
                    status = 'INVITED',
                    invited_by = v_actor_user_id,
                    invited_at = v_invited_at,
                    expires_at = p_expires_at,
                    joined_at = NULL,
                    suspended_at = NULL,
                    revoked_at = NULL,
                    updated_at = CURRENT_TIMESTAMP

                WHERE id = p_target_membership_id
                  AND tenant_id = p_tenant_id;


                IF NOT FOUND THEN
                    RAISE EXCEPTION
                        'Membership reinvitation failed'
                        USING ERRCODE = '40001';
                END IF;


                /*
                 * Expired INVITED -> INVITED:
                 * manually record REINVITED.
                 *
                 * REVOKED -> INVITED is recorded
                 * by the membership event trigger.
                 */

                IF v_previous_status = 'INVITED' THEN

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
                        gen_random_uuid(),
                        p_tenant_id,
                        p_target_membership_id,
                        v_actor_user_id,
                        'REINVITED',
                        'INVITED',
                        'INVITED',
                        v_previous_role_code,
                        v_target_role_code,
                        CURRENT_TIMESTAMP,
                        jsonb_build_object(
                            'reason',
                            'EXPIRED_INVITATION'
                        )
                    );

                END IF;


                RETURN jsonb_build_object(
                    'membership_id',
                    p_target_membership_id,
                    'user_id',
                    v_target_user_id,
                    'previous_status',
                    v_previous_status,
                    'new_status',
                    'INVITED',
                    'role_code',
                    v_target_role_code,
                    'action',
                    'REINVITE'
                );

            END IF;


            /*
             * 12. REACTIVATE.
             */

            IF p_action = 'REACTIVATE' THEN

                IF v_previous_status <> 'SUSPENDED' THEN
                    RAISE EXCEPTION
                        'Only suspended memberships can be reactivated'
                        USING ERRCODE = '22023';
                END IF;


                /*
                 * Expired suspended membership must
                 * be reinvited instead of reactivated.
                 */

                IF EXISTS (
                    SELECT 1
                    FROM public.tenant_user_memberships AS m
                    WHERE m.id = p_target_membership_id
                      AND m.tenant_id = p_tenant_id
                      AND m.expires_at IS NOT NULL
                      AND m.expires_at <= CURRENT_TIMESTAMP
                ) THEN
                    RAISE EXCEPTION
                        'Expired membership must be reinvited instead of reactivated'
                        USING ERRCODE = '22023';
                END IF;


                UPDATE public.tenant_user_memberships

                SET
                    status = 'ACTIVE',
                    suspended_at = NULL,
                    updated_at = CURRENT_TIMESTAMP

                WHERE id = p_target_membership_id
                  AND tenant_id = p_tenant_id;


                IF NOT FOUND THEN
                    RAISE EXCEPTION
                        'Membership reactivation failed'
                        USING ERRCODE = '40001';
                END IF;


                RETURN jsonb_build_object(
                    'membership_id',
                    p_target_membership_id,
                    'user_id',
                    v_target_user_id,
                    'previous_status',
                    v_previous_status,
                    'new_status',
                    'ACTIVE',
                    'role_code',
                    v_target_role_code,
                    'action',
                    'REACTIVATE'
                );

            END IF;


            RAISE EXCEPTION
                'Unsupported membership operation'
                USING ERRCODE = '22023';

        END;

        $function$;


        /*
         * 13. Function ownership.
         */

        ALTER FUNCTION public.aprm_reopen_tenant_membership(
            uuid,
            uuid,
            uuid,
            text,
            text,
            timestamptz
        )
        OWNER TO aprm_rls_validator;


        /*
         * 14. Restrict function execution.
         */

        REVOKE ALL
        ON FUNCTION public.aprm_reopen_tenant_membership(
            uuid,
            uuid,
            uuid,
            text,
            text,
            timestamptz
        )
        FROM PUBLIC;


        GRANT EXECUTE
        ON FUNCTION public.aprm_reopen_tenant_membership(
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
        ON FUNCTION public.aprm_reopen_tenant_membership(
            uuid,
            uuid,
            uuid,
            text,
            text,
            timestamptz
        )
        FROM PUBLIC;

        REVOKE EXECUTE
        ON FUNCTION public.aprm_reopen_tenant_membership(
            uuid,
            uuid,
            uuid,
            text,
            text,
            timestamptz
        )
        FROM risk_raymand;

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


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
            v_version INTEGER;
        BEGIN
            IF current_schema() <> 'public' THEN
                RAISE EXCEPTION
                    'Migration 34 must run in public schema';
            END IF;

            v_version :=
                current_setting('server_version_num')::integer;

            IF v_version < 150000 THEN
                RAISE EXCEPTION
                    'PostgreSQL 15 or later is required';
            END IF;

            IF to_regclass('public.tenant_user_memberships') IS NULL
            OR to_regclass('public.tenant_membership_events') IS NULL
            OR to_regclass('public.tenant_roles') IS NULL
            OR to_regclass('public.role_permissions') IS NULL
            OR to_regclass('public.permissions') IS NULL
            OR to_regclass('public.users') IS NULL
            THEN
                RAISE EXCEPTION
                    'Required membership or RBAC tables are missing';
            END IF;

            IF to_regprocedure(
                'public.aprm_is_valid_tenant_context()'
            ) IS NULL THEN
                RAISE EXCEPTION
                    'Signed tenant context validator is missing';
            END IF;

            IF to_regprocedure(
                'public.aprm_record_membership_event()'
            ) IS NULL THEN
                RAISE EXCEPTION
                    'Membership event trigger function is missing';
            END IF;

            IF NOT EXISTS (
                SELECT 1
                FROM pg_roles
                WHERE rolname = 'risk_raymand'
                  AND rolcanlogin
                  AND NOT rolsuper
                  AND NOT rolbypassrls
            ) THEN
                RAISE EXCEPTION
                    'Application role risk_raymand is missing or misconfigured';
            END IF;

            IF NOT EXISTS (
                SELECT 1
                FROM pg_roles
                WHERE rolname = 'aprm_rls_validator'
                  AND NOT rolcanlogin
                  AND NOT rolsuper
                  AND rolbypassrls
            ) THEN
                RAISE EXCEPTION
                    'Invalid validator role configuration';
            END IF;

            IF EXISTS (
                WITH RECURSIVE role_tree AS (
                    SELECT
                        m.member,
                        m.roleid,
                        ARRAY[m.roleid, m.member] AS path
                    FROM pg_auth_members m
                    WHERE m.member = (
                        SELECT oid
                        FROM pg_roles
                        WHERE rolname = 'risk_raymand'
                    )

                    UNION ALL

                    SELECT
                        rt.member,
                        m.roleid,
                        rt.path || m.roleid
                    FROM role_tree rt
                    JOIN pg_auth_members m
                      ON m.member = rt.roleid
                    WHERE NOT m.roleid = ANY(rt.path)
                )
                SELECT 1
                FROM role_tree
                WHERE roleid = (
                    SELECT oid
                    FROM pg_roles
                    WHERE rolname = 'aprm_rls_validator'
                )
            ) THEN
                RAISE EXCEPTION
                    'Application role must not inherit validator role';
            END IF;

            IF to_regprocedure(
                'public.aprm_reopen_tenant_membership(uuid,uuid,uuid,text,text,timestamp with time zone)'
            ) IS NOT NULL THEN
                RAISE EXCEPTION
                    'Membership reopen function already exists';
            END IF;

            IF NOT EXISTS (
                SELECT 1
                FROM pg_trigger t
                JOIN pg_class c
                  ON c.oid = t.tgrelid
                JOIN pg_namespace n
                  ON n.oid = c.relnamespace
                WHERE n.nspname = 'public'
                  AND c.relname = 'tenant_user_memberships'
                  AND t.tgname =
                      'trg_aprm_record_membership_event'
                  AND NOT t.tgisinternal
                  AND t.tgenabled <> 'D'
                  AND (t.tgtype & 1) = 1
                  AND (t.tgtype & 2) = 2
                  AND (t.tgtype & 4) = 4
                  AND (t.tgtype & 16) = 16
                  AND (t.tgtype & 64) = 0
            ) THEN
                RAISE EXCEPTION
                    'Expected AFTER ROW INSERT OR UPDATE membership trigger is missing or disabled';
            END IF;
        END
        $$;
        SQL);

        DB::statement(
            'GRANT USAGE ON SCHEMA public
             TO aprm_rls_validator'
        );

        DB::statement(
            'GRANT EXECUTE
             ON FUNCTION
                public.aprm_is_valid_tenant_context()
             TO aprm_rls_validator'
        );

        DB::statement(
            'GRANT SELECT
             ON public.users,
                public.tenant_user_memberships,
                public.tenant_roles,
                public.role_permissions,
                public.permissions
             TO aprm_rls_validator'
        );

        DB::statement(
            'GRANT UPDATE (
                status,
                role_code,
                invited_by,
                invited_at,
                joined_at,
                expires_at,
                suspended_at,
                revoked_at
             )
             ON public.tenant_user_memberships
             TO aprm_rls_validator'
        );

        DB::statement(
            'GRANT INSERT
             ON public.tenant_membership_events
             TO aprm_rls_validator'
        );

        DB::unprepared(<<<'SQL'
        CREATE FUNCTION
            public.aprm_reopen_tenant_membership(
                p_tenant_id UUID,
                p_actor_membership_id UUID,
                p_target_membership_id UUID,
                p_action TEXT,
                p_role_code TEXT DEFAULT NULL,
                p_expires_at TIMESTAMPTZ DEFAULT NULL
            )
        RETURNS JSONB
        LANGUAGE plpgsql
        SECURITY DEFINER
        SET search_path = pg_catalog, pg_temp
        AS $function$
        DECLARE
            v_actor_id UUID;
            v_context_tenant_id UUID;

            v_actor_role_code VARCHAR(50);
            v_target_role_code VARCHAR(50);
            v_target_status VARCHAR(20);
            v_target_user_id UUID;
            v_target_user_is_active BOOLEAN;

            v_actor_permissions TEXT[];
            v_target_permissions TEXT[];

            v_now TIMESTAMPTZ := CURRENT_TIMESTAMP;
        BEGIN
            /*
             * Validate parameters.
             */
            IF p_tenant_id IS NULL
               OR p_actor_membership_id IS NULL
               OR p_target_membership_id IS NULL
               OR p_action IS NULL
               OR p_action NOT IN (
                   'REINVITE',
                   'REACTIVATE'
               )
            THEN
                RAISE EXCEPTION
                    'Invalid membership reopen parameters'
                    USING ERRCODE = '22023';
            END IF;

            IF p_action = 'REINVITE' THEN
                IF p_role_code IS NULL
                   OR p_role_code !~ '^[A-Z][A-Z0-9_]{1,49}$'
                   OR (
                       p_expires_at IS NOT NULL
                       AND p_expires_at <= v_now
                   )
                THEN
                    RAISE EXCEPTION
                        'Invalid reinvitation role or expiration'
                        USING ERRCODE = '22023';
                END IF;
            ELSE
                IF p_role_code IS NOT NULL
                   OR p_expires_at IS NOT NULL
                THEN
                    RAISE EXCEPTION
                        'REACTIVATE does not accept role or expiration parameters'
                        USING ERRCODE = '22023';
                END IF;
            END IF;

            /*
             * Validate signed tenant context.
             */
            IF NOT public.aprm_is_valid_tenant_context() THEN
                RAISE EXCEPTION
                    'Invalid signed tenant context'
                    USING ERRCODE = '42501';
            END IF;

            v_context_tenant_id :=
                NULLIF(
                    current_setting('app.tenant_id', true),
                    ''
                )::uuid;

            v_actor_id :=
                NULLIF(
                    current_setting('app.user_id', true),
                    ''
                )::uuid;

            IF v_context_tenant_id IS DISTINCT FROM p_tenant_id
               OR v_actor_id IS NULL
            THEN
                RAISE EXCEPTION
                    'Tenant context mismatch'
                    USING ERRCODE = '42501';
            END IF;

            /*
             * Serialize tenant membership operations.
             */
            PERFORM pg_advisory_xact_lock(
                hashtextextended(
                    p_tenant_id::text,
                    0
                )
            );

            /*
             * Validate actor account, membership and active role.
             */
            SELECT m.role_code
            INTO v_actor_role_code
            FROM public.tenant_user_memberships m
            JOIN public.users u
              ON u.id = m.user_id
            JOIN public.tenant_roles tr
              ON tr.tenant_id = m.tenant_id
             AND tr.role_code = m.role_code
             AND tr.is_active = TRUE
            WHERE m.id = p_actor_membership_id
              AND m.tenant_id = p_tenant_id
              AND m.user_id = v_actor_id
              AND m.status = 'ACTIVE'
              AND u.is_active = TRUE
              AND (
                  m.expires_at IS NULL
                  OR m.expires_at > v_now
              )
            FOR UPDATE OF m;

            IF NOT FOUND THEN
                RAISE EXCEPTION
                    'Actor does not have an active membership or active role'
                    USING ERRCODE = '42501';
            END IF;

            /*
             * Load actor permissions from the active tenant role.
             */
            SELECT COALESCE(
                array_agg(DISTINCT p.code),
                ARRAY[]::TEXT[]
            )
            INTO v_actor_permissions
            FROM public.role_permissions rp
            JOIN public.tenant_roles tr
              ON tr.id = rp.role_id
             AND tr.tenant_id = rp.tenant_id
             AND tr.is_active = TRUE
            JOIN public.permissions p
              ON p.id = rp.permission_id
            WHERE rp.tenant_id = p_tenant_id
              AND tr.role_code = v_actor_role_code;

            IF NOT (
                'user.manage' = ANY(v_actor_permissions)
            ) THEN
                RAISE EXCEPTION
                    'Missing user.manage permission'
                    USING ERRCODE = '42501';
            END IF;

            /*
             * Both reopening operations can assign or restore
             * a tenant role. Require role.assign_permissions.
             */
            IF NOT (
                'role.assign_permissions' = ANY(v_actor_permissions)
            ) THEN
                RAISE EXCEPTION
                    'Missing role.assign_permissions permission'
                    USING ERRCODE = '42501';
            END IF;

            /*
             * Lock target membership and load target account state.
             */
            SELECT
                m.user_id,
                m.status,
                m.role_code,
                u.is_active
            INTO
                v_target_user_id,
                v_target_status,
                v_target_role_code,
                v_target_user_is_active
            FROM public.tenant_user_memberships m
            JOIN public.users u
              ON u.id = m.user_id
            WHERE m.id = p_target_membership_id
              AND m.tenant_id = p_tenant_id
            FOR UPDATE OF m;

            IF NOT FOUND THEN
                RAISE EXCEPTION
                    'Target membership not found'
                    USING ERRCODE = 'P0002';
            END IF;

            IF v_target_user_id = v_actor_id THEN
                RAISE EXCEPTION
                    'Self membership modification is not allowed'
                    USING ERRCODE = '42501';
            END IF;

            IF v_target_role_code = 'OWNER' THEN
                RAISE EXCEPTION
                    'OWNER membership cannot be reopened through this function'
                    USING ERRCODE = '42501';
            END IF;

            /*
             * An inactive user account must not be reinvited
             * or reactivated through this function.
             */
            IF NOT v_target_user_is_active THEN
                RAISE EXCEPTION
                    'Target user account is inactive'
                    USING ERRCODE = '23514';
            END IF;

            /*
             * REINVITE:
             * Reuse the existing membership row.
             */
            IF p_action = 'REINVITE' THEN

                IF v_target_status NOT IN (
                    'REVOKED',
                    'INVITED'
                ) THEN
                    RAISE EXCEPTION
                        'Only revoked or invited memberships can be reinvited'
                        USING ERRCODE = '23514';
                END IF;

                IF v_target_status = 'INVITED' THEN
                    IF EXISTS (
                        SELECT 1
                        FROM public.tenant_user_memberships m
                        WHERE m.id = p_target_membership_id
                          AND m.expires_at IS NOT NULL
                          AND m.expires_at > v_now
                    ) THEN
                        RAISE EXCEPTION
                            'An unexpired invitation cannot be reopened'
                            USING ERRCODE = '23514';
                    END IF;
                END IF;

                IF p_role_code = 'OWNER' THEN
                    RAISE EXCEPTION
                        'OWNER role cannot be assigned through reinvitation'
                        USING ERRCODE = '42501';
                END IF;

                /*
                 * Requested role must exist and be active.
                 */
                PERFORM 1
                FROM public.tenant_roles tr
                WHERE tr.tenant_id = p_tenant_id
                  AND tr.role_code = p_role_code
                  AND tr.is_active = TRUE;

                IF NOT FOUND THEN
                    RAISE EXCEPTION
                        'Requested tenant role does not exist or is inactive'
                        USING ERRCODE = '22023';
                END IF;

                /*
                 * Load requested role permissions.
                 */
                SELECT COALESCE(
                    array_agg(DISTINCT p.code),
                    ARRAY[]::TEXT[]
                )
                INTO v_target_permissions
                FROM public.role_permissions rp
                JOIN public.tenant_roles tr
                  ON tr.id = rp.role_id
                 AND tr.tenant_id = rp.tenant_id
                 AND tr.is_active = TRUE
                JOIN public.permissions p
                  ON p.id = rp.permission_id
                WHERE rp.tenant_id = p_tenant_id
                  AND tr.role_code = p_role_code;

                /*
                 * Prevent privilege escalation.
                 */
                IF NOT (
                    v_target_permissions
                    <@ v_actor_permissions
                ) THEN
                    RAISE EXCEPTION
                        'Requested role exceeds actor privileges'
                        USING ERRCODE = '42501';
                END IF;

                UPDATE public.tenant_user_memberships
                SET
                    status = 'INVITED',
                    role_code = p_role_code,
                    invited_by = v_actor_id,
                    invited_at = v_now,
                    joined_at = NULL,
                    expires_at = p_expires_at,
                    suspended_at = NULL,
                    revoked_at = NULL,
                    updated_at = v_now
                WHERE id = p_target_membership_id
                  AND tenant_id = p_tenant_id;

                /*
                 * Expired INVITED -> INVITED does not fire
                 * a status transition event in the trigger.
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
                        gen_random_uuid(),
                        p_tenant_id,
                        p_target_membership_id,
                        v_actor_id,
                        'REINVITED',
                        'INVITED',
                        'INVITED',
                        v_target_role_code,
                        p_role_code,
                        v_now,
                        jsonb_build_object(
                            'reason',
                            'EXPIRED_INVITATION_REOPENED'
                        )
                    );
                END IF;

                RETURN jsonb_build_object(
                    'success', TRUE,
                    'action', 'REINVITE',
                    'tenant_id', p_tenant_id,
                    'membership_id', p_target_membership_id,
                    'status', 'INVITED',
                    'role_code', p_role_code,
                    'expires_at', p_expires_at
                );
            END IF;

            /*
             * REACTIVATE:
             * Only suspended memberships are eligible.
             */
            IF p_action = 'REACTIVATE' THEN

                IF v_target_status <> 'SUSPENDED' THEN
                    RAISE EXCEPTION
                        'Only suspended memberships can be reactivated'
                        USING ERRCODE = '23514';
                END IF;

                IF EXISTS (
                    SELECT 1
                    FROM public.tenant_user_memberships m
                    WHERE m.id = p_target_membership_id
                      AND m.expires_at IS NOT NULL
                      AND m.expires_at <= v_now
                ) THEN
                    RAISE EXCEPTION
                        'Expired membership cannot be reactivated'
                        USING ERRCODE = '23514';
                END IF;

                /*
                 * Existing target role must still be active.
                 */
                PERFORM 1
                FROM public.tenant_roles tr
                WHERE tr.tenant_id = p_tenant_id
                  AND tr.role_code = v_target_role_code
                  AND tr.is_active = TRUE;

                IF NOT FOUND THEN
                    RAISE EXCEPTION
                        'Target tenant role does not exist or is inactive'
                        USING ERRCODE = '23514';
                END IF;

                /*
                 * Load existing target role permissions.
                 */
                SELECT COALESCE(
                    array_agg(DISTINCT p.code),
                    ARRAY[]::TEXT[]
                )
                INTO v_target_permissions
                FROM public.role_permissions rp
                JOIN public.tenant_roles tr
                  ON tr.id = rp.role_id
                 AND tr.tenant_id = rp.tenant_id
                 AND tr.is_active = TRUE
                JOIN public.permissions p
                  ON p.id = rp.permission_id
                WHERE rp.tenant_id = p_tenant_id
                  AND tr.role_code = v_target_role_code;

                /*
                 * Prevent restoring a membership with privileges
                 * greater than those held by the acting user.
                 */
                IF NOT (
                    v_target_permissions
                    <@ v_actor_permissions
                ) THEN
                    RAISE EXCEPTION
                        'Target role exceeds actor privileges'
                        USING ERRCODE = '42501';
                END IF;

                UPDATE public.tenant_user_memberships
                SET
                    status = 'ACTIVE',
                    joined_at = COALESCE(joined_at, v_now),
                    suspended_at = NULL,
                    updated_at = v_now
                WHERE id = p_target_membership_id
                  AND tenant_id = p_tenant_id;

                RETURN jsonb_build_object(
                    'success', TRUE,
                    'action', 'REACTIVATE',
                    'tenant_id', p_tenant_id,
                    'membership_id', p_target_membership_id,
                    'status', 'ACTIVE',
                    'role_code', v_target_role_code
                );
            END IF;

            RAISE EXCEPTION
                'Unsupported membership action'
                USING ERRCODE = '22023';
        END;
        $function$;
        SQL);

        DB::statement(
            'GRANT CREATE ON SCHEMA public
             TO aprm_rls_validator'
        );

        DB::statement(
            'ALTER FUNCTION
                public.aprm_reopen_tenant_membership(
                    UUID, UUID, UUID, TEXT, TEXT, TIMESTAMPTZ
                )
             OWNER TO aprm_rls_validator'
        );

        DB::statement(
            'REVOKE CREATE ON SCHEMA public
             FROM aprm_rls_validator'
        );

        DB::statement(
            'REVOKE ALL
             ON FUNCTION
                public.aprm_reopen_tenant_membership(
                    UUID, UUID, UUID, TEXT, TEXT, TIMESTAMPTZ
                )
             FROM PUBLIC'
        );

        DB::statement(
            'GRANT EXECUTE
             ON FUNCTION
                public.aprm_reopen_tenant_membership(
                    UUID, UUID, UUID, TEXT, TEXT, TIMESTAMPTZ
                )
             TO risk_raymand'
        );
    }

    public function down(): void
    {
        DB::unprepared(<<<'SQL'
        DROP FUNCTION IF EXISTS
            public.aprm_reopen_tenant_membership(
                UUID,
                UUID,
                UUID,
                TEXT,
                TEXT,
                TIMESTAMPTZ
            );
        SQL);
    }
};

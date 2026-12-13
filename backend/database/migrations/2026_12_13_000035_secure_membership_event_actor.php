
<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    public function up(): void
    {
        DB::unprepared(<<<'SQL'
        DO $$
        BEGIN
            IF current_schema() <> 'public' THEN
                RAISE EXCEPTION
                    'Migration 35 must run in public schema';
            END IF;

            IF to_regclass(
                'public.tenant_user_memberships'
            ) IS NULL
            OR to_regclass(
                'public.tenant_membership_events'
            ) IS NULL
            OR to_regclass(
                'public.users'
            ) IS NULL
            THEN
                RAISE EXCEPTION
                    'Required membership tables are missing';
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
                    'Invalid application role configuration';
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
                    'Application role inherits validator privileges';
            END IF;

            /*
             * Require exactly one enabled AFTER ROW
             * INSERT OR UPDATE trigger.
             */
            IF (
                SELECT COUNT(*)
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
            ) <> 1 THEN
                RAISE EXCEPTION
                    'Expected membership event trigger is missing or invalid';
            END IF;

            /*
             * Require extended event types.
             */
            IF NOT EXISTS (
                SELECT 1
                FROM pg_constraint
                WHERE conrelid =
                    'public.tenant_membership_events'::regclass
                  AND conname =
                    'chk_membership_events_type'
                  AND pg_get_constraintdef(oid) LIKE
                    '%REINVITED%'
                  AND pg_get_constraintdef(oid) LIKE
                    '%REACTIVATED%'
            ) THEN
                RAISE EXCEPTION
                    'Extended membership event constraint is missing';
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
                public.tenant_user_memberships
             TO aprm_rls_validator'
        );

        DB::statement(
            'GRANT INSERT
             ON public.tenant_membership_events
             TO aprm_rls_validator'
        );

        DB::unprepared(<<<'SQL'
        CREATE OR REPLACE FUNCTION
            public.aprm_record_membership_event()
        RETURNS TRIGGER
        LANGUAGE plpgsql
        SECURITY DEFINER
        SET search_path = pg_catalog, pg_temp
        AS $function$
        DECLARE
            v_actor_id UUID;
            v_context_tenant_id UUID;
            v_event_type VARCHAR(30);
        BEGIN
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
                    current_setting(
                        'app.tenant_id',
                        true
                    ),
                    ''
                )::uuid;

            v_actor_id :=
                NULLIF(
                    current_setting(
                        'app.user_id',
                        true
                    ),
                    ''
                )::uuid;

            IF v_actor_id IS NULL
               OR v_context_tenant_id IS NULL
               OR v_context_tenant_id IS DISTINCT FROM
                  NEW.tenant_id
            THEN
                RAISE EXCEPTION
                    'Invalid actor or tenant context'
                    USING ERRCODE = '42501';
            END IF;

            /*
             * Actor must be an active user with an active
             * membership in the same tenant.
             */
            PERFORM 1
            FROM public.users u
            JOIN public.tenant_user_memberships m
              ON m.user_id = u.id
            WHERE u.id = v_actor_id
              AND u.is_active = TRUE
              AND m.tenant_id = NEW.tenant_id
              AND m.status = 'ACTIVE'
              AND (
                  m.expires_at IS NULL
                  OR m.expires_at > CURRENT_TIMESTAMP
              )
            FOR SHARE OF u, m;

            IF NOT FOUND THEN
                RAISE EXCEPTION
                    'Actor must have an active tenant membership'
                    USING ERRCODE = '42501';
            END IF;

            /*
             * Initial invitation.
             */
            IF TG_OP = 'INSERT' THEN

                IF NEW.invited_by IS DISTINCT FROM v_actor_id
                   OR NEW.status <> 'INVITED'
                   OR NEW.invited_at IS NULL
                THEN
                    RAISE EXCEPTION
                        'Invalid initial membership state'
                        USING ERRCODE = '23514';
                END IF;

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
                    NEW.tenant_id,
                    NEW.id,
                    v_actor_id,
                    'INVITED',
                    NULL,
                    NEW.status,
                    NULL,
                    NEW.role_code,
                    CURRENT_TIMESTAMP,
                    '{}'::jsonb
                );

                RETURN NEW;
            END IF;

            /*
             * Immutable identity fields.
             */
            IF NEW.id IS DISTINCT FROM OLD.id
               OR NEW.tenant_id IS DISTINCT FROM OLD.tenant_id
               OR NEW.user_id IS DISTINCT FROM OLD.user_id
            THEN
                RAISE EXCEPTION
                    'Membership identity fields cannot be changed'
                    USING ERRCODE = '23514';
            END IF;

            /*
             * Invitation actor may only become the
             * currently authenticated actor.
             */
            IF NEW.invited_by IS DISTINCT FROM OLD.invited_by
               AND NEW.invited_by IS DISTINCT FROM v_actor_id
            THEN
                RAISE EXCEPTION
                    'Invalid invited_by modification'
                    USING ERRCODE = '23514';
            END IF;

            /*
             * Record status transitions.
             */
            IF NEW.status IS DISTINCT FROM OLD.status THEN

                v_event_type := CASE
                    WHEN OLD.status = 'REVOKED'
                         AND NEW.status = 'INVITED'
                        THEN 'REINVITED'

                    WHEN OLD.status = 'SUSPENDED'
                         AND NEW.status = 'ACTIVE'
                        THEN 'REACTIVATED'

                    WHEN NEW.status = 'ACTIVE'
                        THEN 'ACTIVATED'

                    WHEN NEW.status = 'SUSPENDED'
                        THEN 'SUSPENDED'

                    WHEN NEW.status = 'REVOKED'
                        THEN 'REVOKED'

                    WHEN NEW.status = 'INVITED'
                        THEN 'REINVITED'

                    ELSE NULL
                END;

                IF v_event_type IS NULL THEN
                    RAISE EXCEPTION
                        'Unsupported membership status transition'
                        USING ERRCODE = '23514';
                END IF;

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
                    NEW.tenant_id,
                    NEW.id,
                    v_actor_id,
                    v_event_type,
                    OLD.status,
                    NEW.status,
                    OLD.role_code,
                    NEW.role_code,
                    CURRENT_TIMESTAMP,
                    '{}'::jsonb
                );
            END IF;

            /*
             * Record role changes separately.
             */
            IF NEW.role_code IS DISTINCT FROM OLD.role_code THEN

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
                    NEW.tenant_id,
                    NEW.id,
                    v_actor_id,
                    'ROLE_CHANGED',
                    OLD.status,
                    NEW.status,
                    OLD.role_code,
                    NEW.role_code,
                    CURRENT_TIMESTAMP,
                    '{}'::jsonb
                );
            END IF;

            RETURN NEW;
        END;
        $function$;
        SQL);

        DB::statement(
            'GRANT CREATE ON SCHEMA public
             TO aprm_rls_validator'
        );

        DB::statement(
            'ALTER FUNCTION
                public.aprm_record_membership_event()
             OWNER TO aprm_rls_validator'
        );

        DB::statement(
            'REVOKE CREATE ON SCHEMA public
             FROM aprm_rls_validator'
        );

        DB::statement(
            'REVOKE ALL
             ON FUNCTION
                public.aprm_record_membership_event()
             FROM PUBLIC, risk_raymand'
        );
    }

    public function down(): void
    {
        /*
         * Migration 35 replaces the trigger function
         * introduced in Migration 32.
         *
         * Restore the Migration 32 implementation.
         */
        DB::unprepared(<<<'SQL'
        CREATE OR REPLACE FUNCTION
            public.aprm_record_membership_event()
        RETURNS TRIGGER
        LANGUAGE plpgsql
        SECURITY DEFINER
        SET search_path = pg_catalog, pg_temp
        AS $function$
        DECLARE
            v_actor_id UUID;
            v_context_tenant_id UUID;
        BEGIN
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

            IF v_context_tenant_id IS DISTINCT FROM NEW.tenant_id
               OR v_actor_id IS NULL
            THEN
                RAISE EXCEPTION
                    'Invalid actor context'
                    USING ERRCODE = '42501';
            END IF;

            PERFORM 1
            FROM public.users u
            JOIN public.tenant_user_memberships m
              ON m.user_id = u.id
            WHERE u.id = v_actor_id
              AND u.is_active = TRUE
              AND m.tenant_id = NEW.tenant_id
              AND m.status = 'ACTIVE'
              AND (
                  m.expires_at IS NULL
                  OR m.expires_at > CURRENT_TIMESTAMP
              )
            FOR SHARE OF u, m;

            IF NOT FOUND THEN
                RAISE EXCEPTION
                    'Actor must have an active tenant membership'
                    USING ERRCODE = '42501';
            END IF;

            IF TG_OP = 'INSERT' THEN

                IF NEW.invited_by IS DISTINCT FROM v_actor_id
                   OR NEW.status <> 'INVITED'
                   OR NEW.invited_at IS NULL
                THEN
                    RAISE EXCEPTION
                        'Invalid initial membership event'
                        USING ERRCODE = '23514';
                END IF;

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
                    NEW.tenant_id,
                    NEW.id,
                    v_actor_id,
                    'INVITED',
                    NULL,
                    NEW.status,
                    NULL,
                    NEW.role_code,
                    CURRENT_TIMESTAMP,
                    '{}'::jsonb
                );

                RETURN NEW;
            END IF;

            IF NEW.id IS DISTINCT FROM OLD.id
               OR NEW.tenant_id IS DISTINCT FROM OLD.tenant_id
               OR NEW.user_id IS DISTINCT FROM OLD.user_id
            THEN
                RAISE EXCEPTION
                    'Membership identity fields are immutable'
                    USING ERRCODE = '23514';
            END IF;

            IF NEW.invited_by IS DISTINCT FROM OLD.invited_by
               AND NEW.invited_by IS DISTINCT FROM v_actor_id
            THEN
                RAISE EXCEPTION
                    'Invalid invitation actor change'
                    USING ERRCODE = '23514';
            END IF;

            IF NEW.status IS DISTINCT FROM OLD.status THEN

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
                    NEW.tenant_id,
                    NEW.id,
                    v_actor_id,
                    CASE
                        WHEN OLD.status = 'REVOKED'
                             AND NEW.status = 'INVITED'
                            THEN 'REINVITED'
                        WHEN OLD.status = 'SUSPENDED'
                             AND NEW.status = 'ACTIVE'
                            THEN 'REACTIVATED'
                        WHEN NEW.status = 'ACTIVE'
                            THEN 'ACTIVATED'
                        WHEN NEW.status = 'SUSPENDED'
                            THEN 'SUSPENDED'
                        WHEN NEW.status = 'REVOKED'
                            THEN 'REVOKED'
                        WHEN NEW.status = 'INVITED'
                            THEN 'REINVITED'
                        ELSE NULL
                    END,
                    OLD.status,
                    NEW.status,
                    OLD.role_code,
                    NEW.role_code,
                    CURRENT_TIMESTAMP,
                    '{}'::jsonb
                );
            END IF;

            IF NEW.role_code IS DISTINCT FROM OLD.role_code THEN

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
                    NEW.tenant_id,
                    NEW.id,
                    v_actor_id,
                    'ROLE_CHANGED',
                    OLD.status,
                    NEW.status,
                    OLD.role_code,
                    NEW.role_code,
                    CURRENT_TIMESTAMP,
                    '{}'::jsonb
                );
            END IF;

            RETURN NEW;
        END;
        $function$;

        ALTER FUNCTION
            public.aprm_record_membership_event()
        OWNER TO aprm_rls_validator;

        REVOKE ALL
        ON FUNCTION
            public.aprm_record_membership_event()
        FROM PUBLIC, risk_raymand;
        SQL);
    }
};

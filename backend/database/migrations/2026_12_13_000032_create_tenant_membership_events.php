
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
                    'Migration 32 must run in public schema';
            END IF;

            IF to_regclass(
                'public.tenant_user_memberships'
            ) IS NULL THEN
                RAISE EXCEPTION
                    'tenant_user_memberships table is missing';
            END IF;

            IF to_regclass('public.users') IS NULL THEN
                RAISE EXCEPTION
                    'users table is missing';
            END IF;

            IF to_regprocedure(
                'public.aprm_is_valid_tenant_context()'
            ) IS NULL THEN
                RAISE EXCEPTION
                    'Signed tenant context validator is missing';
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
                    'Invalid application role risk_raymand';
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
                    'Invalid validator role aprm_rls_validator';
            END IF;

            IF to_regclass(
                'public.tenant_membership_events'
            ) IS NOT NULL THEN
                RAISE EXCEPTION
                    'tenant_membership_events already exists';
            END IF;

            IF EXISTS (
                SELECT 1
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
            ) THEN
                RAISE EXCEPTION
                    'A membership event trigger already exists';
            END IF;
        END
        $$;
        SQL);

        DB::statement(
            'CREATE TABLE public.tenant_membership_events (
                id UUID PRIMARY KEY,
                tenant_id UUID NOT NULL,
                membership_id UUID NOT NULL,
                actor_user_id UUID NOT NULL,
                event_type VARCHAR(30) NOT NULL,
                previous_status VARCHAR(20) NULL,
                new_status VARCHAR(20) NULL,
                previous_role_code VARCHAR(50) NULL,
                new_role_code VARCHAR(50) NULL,
                occurred_at TIMESTAMPTZ NOT NULL
                    DEFAULT CURRENT_TIMESTAMP,
                metadata JSONB NOT NULL DEFAULT
                    \'{}\'::jsonb,

                CONSTRAINT fk_membership_events_tenant
                    FOREIGN KEY (tenant_id)
                    REFERENCES public.tenants(id)
                    ON DELETE RESTRICT,

                CONSTRAINT fk_membership_events_membership
                    FOREIGN KEY (tenant_id, membership_id)
                    REFERENCES public.tenant_user_memberships
                        (tenant_id, id)
                    ON DELETE RESTRICT,

                CONSTRAINT fk_membership_events_actor
                    FOREIGN KEY (actor_user_id)
                    REFERENCES public.users(id)
                    ON DELETE RESTRICT,

                CONSTRAINT chk_membership_events_type
                    CHECK (
                        event_type IN (
                            \'INVITED\',
                            \'ACTIVATED\',
                            \'SUSPENDED\',
                            \'REVOKED\',
                            \'ROLE_CHANGED\'
                        )
                    ),

                CONSTRAINT chk_membership_events_previous_status
                    CHECK (
                        previous_status IS NULL
                        OR previous_status IN (
                            \'INVITED\',
                            \'ACTIVE\',
                            \'SUSPENDED\',
                            \'REVOKED\'
                        )
                    ),

                CONSTRAINT chk_membership_events_new_status
                    CHECK (
                        new_status IS NULL
                        OR new_status IN (
                            \'INVITED\',
                            \'ACTIVE\',
                            \'SUSPENDED\',
                            \'REVOKED\'
                        )
                    ),

                CONSTRAINT chk_membership_events_metadata_object
                    CHECK (
                        jsonb_typeof(metadata) = \'object\'
                    )
            )'
        );

        DB::statement(
            'CREATE INDEX idx_membership_events_tenant_time
             ON public.tenant_membership_events
             (tenant_id, occurred_at DESC)'
        );

        DB::statement(
            'CREATE INDEX idx_membership_events_membership_time
             ON public.tenant_membership_events
             (tenant_id, membership_id, occurred_at DESC)'
        );

        DB::statement(
            'CREATE INDEX idx_membership_events_actor_time
             ON public.tenant_membership_events
             (tenant_id, actor_user_id, occurred_at DESC)'
        );

        DB::statement(
            'CREATE INDEX idx_membership_events_type_time
             ON public.tenant_membership_events
             (tenant_id, event_type, occurred_at DESC)'
        );

        DB::statement(
            'ALTER TABLE public.tenant_membership_events
             ENABLE ROW LEVEL SECURITY'
        );

        DB::statement(
            'ALTER TABLE public.tenant_membership_events
             FORCE ROW LEVEL SECURITY'
        );

        DB::unprepared(<<<'SQL'
        CREATE POLICY aprm_membership_events_select
        ON public.tenant_membership_events
        AS PERMISSIVE
        FOR SELECT
        TO risk_raymand
        USING (
            public.aprm_is_valid_tenant_context()
            AND tenant_id = NULLIF(
                current_setting('app.tenant_id', true),
                ''
            )::uuid
        );
        SQL);

        DB::statement(
            'REVOKE ALL
             ON TABLE public.tenant_membership_events
             FROM PUBLIC'
        );

        DB::statement(
            'REVOKE INSERT, UPDATE, DELETE, TRUNCATE
             ON TABLE public.tenant_membership_events
             FROM risk_raymand'
        );

        DB::statement(
            'GRANT SELECT
             ON TABLE public.tenant_membership_events
             TO risk_raymand'
        );

        DB::statement(
            'GRANT USAGE ON SCHEMA public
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
        CREATE FUNCTION public.aprm_record_membership_event()
        RETURNS TRIGGER
        LANGUAGE plpgsql
        SECURITY DEFINER
        SET search_path = pg_catalog, pg_temp
        AS $function$
        DECLARE
            v_actor_id UUID;
            v_context_tenant_id UUID;
            v_event_type VARCHAR(30);
            v_previous_status VARCHAR(20);
            v_new_status VARCHAR(20);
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

            IF v_context_tenant_id IS NULL
               OR v_actor_id IS NULL
               OR v_context_tenant_id <> NEW.tenant_id
            THEN
                RAISE EXCEPTION
                    'Invalid membership event actor context'
                    USING ERRCODE = '42501';
            END IF;

            /*
             * Validate active actor and membership.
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
                    'Actor must have an active membership'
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

            /*
             * Protect immutable membership identity.
             */
            IF NEW.id IS DISTINCT FROM OLD.id
               OR NEW.tenant_id IS DISTINCT FROM OLD.tenant_id
               OR NEW.user_id IS DISTINCT FROM OLD.user_id
            THEN
                RAISE EXCEPTION
                    'Membership identity fields are immutable'
                    USING ERRCODE = '23514';
            END IF;

            /*
             * invited_by can only be changed to the
             * currently authenticated actor.
             */
            IF NEW.invited_by IS DISTINCT FROM OLD.invited_by
               AND NEW.invited_by IS DISTINCT FROM v_actor_id
            THEN
                RAISE EXCEPTION
                    'Invalid invitation actor change'
                    USING ERRCODE = '23514';
            END IF;

            /*
             * Record status transition.
             */
            IF NEW.status IS DISTINCT FROM OLD.status THEN

                v_previous_status := OLD.status;
                v_new_status := NEW.status;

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
                    v_previous_status,
                    v_new_status,
                    OLD.role_code,
                    NEW.role_code,
                    CURRENT_TIMESTAMP,
                    '{}'::jsonb
                );
            END IF;

            /*
             * Record role transition independently.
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

        DB::unprepared(<<<'SQL'
        CREATE TRIGGER trg_aprm_record_membership_event
        AFTER INSERT OR UPDATE
        ON public.tenant_user_memberships
        FOR EACH ROW
        EXECUTE FUNCTION
            public.aprm_record_membership_event();
        SQL);
    }

    public function down(): void
    {
        DB::unprepared(<<<'SQL'
        DROP TRIGGER IF EXISTS
            trg_aprm_record_membership_event
        ON public.tenant_user_memberships;

        DROP FUNCTION IF EXISTS
            public.aprm_record_membership_event();

        DROP POLICY IF EXISTS
            aprm_membership_events_select
        ON public.tenant_membership_events;

        DROP TABLE IF EXISTS
            public.tenant_membership_events;
        SQL);
    }
};

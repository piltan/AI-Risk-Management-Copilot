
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

            IF to_regclass(
                'public.tenant_user_memberships'
            ) IS NULL THEN
                RAISE EXCEPTION
                    'tenant_user_memberships table is missing';
            END IF;

            IF to_regclass(
                'public.users'
            ) IS NULL THEN
                RAISE EXCEPTION
                    'users table is missing';
            END IF;

            IF to_regclass(
                'public.tenants'
            ) IS NULL THEN
                RAISE EXCEPTION
                    'tenants table is missing';
            END IF;

            IF to_regprocedure(
                'public.aprm_is_valid_tenant_context()'
            ) IS NULL THEN
                RAISE EXCEPTION
                    'Tenant context validator is missing';
            END IF;

            IF to_regclass(
                'public.tenant_membership_events'
            ) IS NOT NULL THEN
                RAISE EXCEPTION
                    'tenant_membership_events already exists';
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

            IF NOT EXISTS (
                SELECT 1
                FROM information_schema.columns
                WHERE table_schema = 'public'
                  AND table_name = 'tenant_user_memberships'
                  AND column_name = 'expires_at'
            ) THEN
                RAISE EXCEPTION
                    'Membership expires_at column is missing';
            END IF;

        END;
        $$;


        /*
         * 2. Create immutable membership event log.
         */

        CREATE TABLE public.tenant_membership_events (

            id uuid PRIMARY KEY,

            tenant_id uuid NOT NULL,

            membership_id uuid NOT NULL,

            actor_user_id uuid NOT NULL,

            event_type varchar(30) NOT NULL,

            previous_status varchar(20),

            new_status varchar(20),

            previous_role_code varchar(50),

            new_role_code varchar(50),

            occurred_at timestamptz NOT NULL
                DEFAULT CURRENT_TIMESTAMP,

            metadata jsonb NOT NULL
                DEFAULT '{}'::jsonb,

            CONSTRAINT fk_membership_events_tenant
                FOREIGN KEY (tenant_id)
                REFERENCES public.tenants(id)
                ON DELETE RESTRICT,

            CONSTRAINT fk_membership_events_membership
                FOREIGN KEY (tenant_id, membership_id)
                REFERENCES public.tenant_user_memberships(
                    tenant_id,
                    id
                )
                ON DELETE RESTRICT,

            CONSTRAINT fk_membership_events_actor
                FOREIGN KEY (actor_user_id)
                REFERENCES public.users(id)
                ON DELETE RESTRICT,

            CONSTRAINT chk_membership_events_type
                CHECK (
                    event_type IN (
                        'INVITED',
                        'ACTIVATED',
                        'SUSPENDED',
                        'REVOKED',
                        'ROLE_CHANGED'
                    )
                ),

            CONSTRAINT chk_membership_events_previous_status
                CHECK (
                    previous_status IS NULL
                    OR previous_status IN (
                        'INVITED',
                        'ACTIVE',
                        'SUSPENDED',
                        'REVOKED'
                    )
                ),

            CONSTRAINT chk_membership_events_new_status
                CHECK (
                    new_status IS NULL
                    OR new_status IN (
                        'INVITED',
                        'ACTIVE',
                        'SUSPENDED',
                        'REVOKED'
                    )
                ),

            CONSTRAINT chk_membership_events_metadata
                CHECK (
                    jsonb_typeof(metadata) = 'object'
                )

        );


        /*
         * 3. Indexes.
         */

        CREATE INDEX idx_membership_events_tenant_time
            ON public.tenant_membership_events (
                tenant_id,
                occurred_at DESC
            );

        CREATE INDEX idx_membership_events_membership_time
            ON public.tenant_membership_events (
                tenant_id,
                membership_id,
                occurred_at DESC
            );

        CREATE INDEX idx_membership_events_actor_time
            ON public.tenant_membership_events (
                tenant_id,
                actor_user_id,
                occurred_at DESC
            );

        CREATE INDEX idx_membership_events_type_time
            ON public.tenant_membership_events (
                tenant_id,
                event_type,
                occurred_at DESC
            );


        /*
         * 4. Enable and force RLS.
         */

        ALTER TABLE public.tenant_membership_events
            ENABLE ROW LEVEL SECURITY;

        ALTER TABLE public.tenant_membership_events
            FORCE ROW LEVEL SECURITY;


        /*
         * 5. Restrict application privileges.
         */

        REVOKE ALL
        ON TABLE public.tenant_membership_events
        FROM PUBLIC;

        REVOKE ALL
        ON TABLE public.tenant_membership_events
        FROM risk_raymand;

        GRANT SELECT
        ON TABLE public.tenant_membership_events
        TO risk_raymand;


        /*
         * 6. Tenant-scoped SELECT policy.
         */

        CREATE POLICY aprm_membership_events_select
        ON public.tenant_membership_events
        FOR SELECT
        TO risk_raymand
        USING (
            public.aprm_is_valid_tenant_context()
            AND tenant_id =
                NULLIF(
                    current_setting(
                        'app.tenant_id',
                        TRUE
                    ),
                    ''
                )::uuid
        );


        /*
         * 7. Validator minimum privileges.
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
            public.tenant_user_memberships
        TO aprm_rls_validator;

        GRANT INSERT
        ON TABLE public.tenant_membership_events
        TO aprm_rls_validator;


        /*
         * 8. Secure event recording function.
         */

        CREATE FUNCTION public.aprm_record_membership_event()

        RETURNS trigger

        LANGUAGE plpgsql

        SECURITY DEFINER

        SET search_path = pg_catalog, pg_temp

        AS $function$

        DECLARE

            v_actor_user_id uuid;
            v_context_user_id uuid;
            v_context_tenant_id uuid;
            v_event_type text;

        BEGIN

            /*
             * 8.1 Validate signed context.
             */

            IF public.aprm_is_valid_tenant_context()
               IS DISTINCT FROM TRUE
            THEN
                RAISE EXCEPTION
                    'Invalid tenant context for membership event'
                    USING ERRCODE = '42501';
            END IF;


            /*
             * 8.2 Resolve context.
             */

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
            THEN
                RAISE EXCEPTION
                    'Tenant context actor or tenant is missing'
                    USING ERRCODE = '42501';
            END IF;


            IF v_context_tenant_id <> NEW.tenant_id
            THEN
                RAISE EXCEPTION
                    'Membership event tenant mismatch'
                    USING ERRCODE = '42501';
            END IF;


            /*
             * 8.3 Validate active actor account.
             */

            IF NOT EXISTS (
                SELECT 1
                FROM public.users u
                WHERE u.id = v_context_user_id
                  AND u.is_active = TRUE
            ) THEN
                RAISE EXCEPTION
                    'Authenticated actor is inactive or missing'
                    USING ERRCODE = '42501';
            END IF;


            /*
             * 8.4 Validate active actor membership.
             */

            IF NOT EXISTS (
                SELECT 1
                FROM public.tenant_user_memberships m
                WHERE m.tenant_id = v_context_tenant_id
                  AND m.user_id = v_context_user_id
                  AND m.status = 'ACTIVE'
                  AND (
                      m.expires_at IS NULL
                      OR m.expires_at > CURRENT_TIMESTAMP
                  )
            ) THEN
                RAISE EXCEPTION
                    'Actor has no active tenant membership'
                    USING ERRCODE = '42501';
            END IF;


            /*
             * 8.5 INSERT: initial invitation.
             */

            IF TG_OP = 'INSERT' THEN

                v_actor_user_id := v_context_user_id;

                IF NEW.invited_by IS DISTINCT FROM
                   v_actor_user_id
                THEN
                    RAISE EXCEPTION
                        'Invitation actor does not match signed context'
                        USING ERRCODE = '42501';
                END IF;

                IF NEW.status <> 'INVITED'
                   OR NEW.invited_at IS NULL
                THEN
                    RAISE EXCEPTION
                        'New membership must be a valid invitation'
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
                    v_actor_user_id,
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
             * 8.6 UPDATE: protect identity.
             */

            IF TG_OP = 'UPDATE' THEN

                v_actor_user_id := v_context_user_id;

                IF OLD.id IS DISTINCT FROM NEW.id
                   OR OLD.tenant_id IS DISTINCT FROM NEW.tenant_id
                   OR OLD.user_id IS DISTINCT FROM NEW.user_id
                THEN
                    RAISE EXCEPTION
                        'Membership identity fields are immutable'
                        USING ERRCODE = '23514';
                END IF;


                IF OLD.invited_by IS DISTINCT FROM NEW.invited_by
                   AND NEW.invited_by IS DISTINCT FROM
                       v_actor_user_id
                THEN
                    RAISE EXCEPTION
                        'Invalid invitation actor modification'
                        USING ERRCODE = '42501';
                END IF;


                /*
                 * Status transition events.
                 */

                IF OLD.status IS DISTINCT FROM NEW.status THEN

                    CASE

                        WHEN OLD.status = 'REVOKED'
                             AND NEW.status = 'INVITED'
                        THEN
                            v_event_type := 'REINVITED';

                        WHEN OLD.status = 'SUSPENDED'
                             AND NEW.status = 'ACTIVE'
                        THEN
                            v_event_type := 'REACTIVATED';

                        WHEN NEW.status = 'ACTIVE'
                        THEN
                            v_event_type := 'ACTIVATED';

                        WHEN NEW.status = 'SUSPENDED'
                        THEN
                            v_event_type := 'SUSPENDED';

                        WHEN NEW.status = 'REVOKED'
                        THEN
                            v_event_type := 'REVOKED';

                        WHEN NEW.status = 'INVITED'
                        THEN
                            v_event_type := 'REINVITED';

                        ELSE
                            RAISE EXCEPTION
                                'Unsupported membership transition'
                                USING ERRCODE = '23514';

                    END CASE;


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
                        v_actor_user_id,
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
                 * Role changes are independent events.
                 */

                IF OLD.role_code IS DISTINCT FROM NEW.role_code THEN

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
                        v_actor_user_id,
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

            END IF;


            RAISE EXCEPTION
                'Unsupported trigger operation: %',
                TG_OP
                USING ERRCODE = '0A000';

        END;

        $function$;


        /*
         * 9. Transfer ownership securely.
         */

        GRANT CREATE
        ON SCHEMA public
        TO aprm_rls_validator;

        ALTER FUNCTION public.aprm_record_membership_event()
        OWNER TO aprm_rls_validator;

        REVOKE CREATE
        ON SCHEMA public
        FROM aprm_rls_validator;


        /*
         * 10. Restrict direct execution.
         */

        REVOKE ALL
        ON FUNCTION public.aprm_record_membership_event()
        FROM PUBLIC;

        REVOKE ALL
        ON FUNCTION public.aprm_record_membership_event()
        FROM risk_raymand;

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

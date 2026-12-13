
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
            IF to_regclass(
                'public.tenant_membership_events'
            ) IS NULL THEN
                RAISE EXCEPTION
                    'tenant_membership_events table is missing';
            END IF;

            IF to_regprocedure(
                'public.aprm_record_membership_event()'
            ) IS NULL THEN
                RAISE EXCEPTION
                    'Membership event trigger function is missing';
            END IF;
        END;
        $$;


        /*
         * 1. Extend supported event types.
         */

        ALTER TABLE public.tenant_membership_events
        DROP CONSTRAINT chk_membership_events_type;

        ALTER TABLE public.tenant_membership_events
        ADD CONSTRAINT chk_membership_events_type
        CHECK (
            event_type IN (
                'INVITED',
                'REINVITED',
                'ACTIVATED',
                'REACTIVATED',
                'SUSPENDED',
                'REVOKED',
                'ROLE_CHANGED'
            )
        );


        /*
         * 2. Replace event trigger function.
         */

        CREATE OR REPLACE FUNCTION
        public.aprm_record_membership_event()

        RETURNS trigger

        LANGUAGE plpgsql

        SECURITY DEFINER

        SET search_path = pg_catalog, public

        AS $function$

        DECLARE
            v_actor_user_id uuid;
            v_context_tenant uuid;
            v_event_type text;

        BEGIN

            /*
             * Validate signed tenant context.
             */

            IF public.aprm_is_valid_tenant_context()
               IS DISTINCT FROM TRUE
            THEN
                RAISE EXCEPTION
                    'Invalid tenant context for membership event'
                    USING ERRCODE = '42501';
            END IF;


            v_context_tenant :=
                NULLIF(
                    current_setting('app.tenant_id', TRUE),
                    ''
                )::uuid;

            IF v_context_tenant IS NULL
               OR v_context_tenant <> NEW.tenant_id
            THEN
                RAISE EXCEPTION
                    'Membership event tenant context mismatch'
                    USING ERRCODE = '42501';
            END IF;


            /*
             * INSERT = initial invitation.
             */

            IF TG_OP = 'INSERT' THEN

                v_actor_user_id := NEW.invited_by;

                IF v_actor_user_id IS NULL THEN
                    RAISE EXCEPTION
                        'Invitation actor is required'
                        USING ERRCODE = '23502';
                END IF;

                IF NEW.status <> 'INVITED' THEN
                    RAISE EXCEPTION
                        'New membership must start as INVITED'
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
             * UPDATE = authenticated actor.
             */

            v_actor_user_id :=
                NULLIF(
                    current_setting('app.user_id', TRUE),
                    ''
                )::uuid;

            IF v_actor_user_id IS NULL THEN
                RAISE EXCEPTION
                    'Membership event actor is missing'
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

                    WHEN OLD.status = 'INVITED'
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
             * Role changes are separate events.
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

        END;

        $function$;


        /*
         * 3. Ensure secure function ownership and ACL.
         */

        ALTER FUNCTION public.aprm_record_membership_event()
        OWNER TO aprm_rls_validator;

        REVOKE ALL
        ON FUNCTION public.aprm_record_membership_event()
        FROM PUBLIC;

        SQL);
    }


    public function down(): void
    {
        DB::unprepared(<<<'SQL'

        DO $$
        BEGIN

            IF EXISTS (
                SELECT 1
                FROM public.tenant_membership_events
                WHERE event_type IN (
                    'REINVITED',
                    'REACTIVATED'
                )
            ) THEN
                RAISE EXCEPTION
                    'Cannot rollback: new membership event types already exist';
            END IF;

        END;
        $$;


        ALTER TABLE public.tenant_membership_events
        DROP CONSTRAINT chk_membership_events_type;

        ALTER TABLE public.tenant_membership_events
        ADD CONSTRAINT chk_membership_events_type
        CHECK (
            event_type IN (
                'INVITED',
                'ACTIVATED',
                'SUSPENDED',
                'REVOKED',
                'ROLE_CHANGED'
            )
        );

        SQL);
    }
};

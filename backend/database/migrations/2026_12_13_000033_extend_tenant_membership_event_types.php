
<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    public function up(): void
    {
        DB::unprepared(<<<'SQL'

        /*
         * 1. Preflight validation.
         */

        DO $$
        BEGIN

            IF to_regclass(
                'public.tenant_membership_events'
            ) IS NULL THEN
                RAISE EXCEPTION
                    'tenant_membership_events table is missing';
            END IF;

            IF to_regclass(
                'public.tenant_user_memberships'
            ) IS NULL THEN
                RAISE EXCEPTION
                    'tenant_user_memberships table is missing';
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
                  AND (t.tgtype & 2) = 0
                  AND (t.tgtype & 4) = 4
                  AND (t.tgtype & 8) = 0
                  AND (t.tgtype & 16) = 16
                  AND (t.tgtype & 32) = 0
                  AND (t.tgtype & 64) = 0
            ) THEN
                RAISE EXCEPTION
                    'Expected AFTER ROW INSERT OR UPDATE trigger is missing or invalid';
            END IF;

        END;
        $$;


        /*
         * 2. Extend event type constraint.
         */

        ALTER TABLE public.tenant_membership_events
            DROP CONSTRAINT
                chk_membership_events_type;

        ALTER TABLE public.tenant_membership_events
            ADD CONSTRAINT chk_membership_events_type
            CHECK (
                event_type IN (
                    'INVITED',
                    'ACTIVATED',
                    'SUSPENDED',
                    'REVOKED',
                    'ROLE_CHANGED',
                    'REINVITED',
                    'REACTIVATED'
                )
            );


        /*
         * 3. Replace trigger function.
         */

        CREATE OR REPLACE FUNCTION
            public.aprm_record_membership_event()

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
             * 3.1 Signed tenant context validation.
             */

            IF public.aprm_is_valid_tenant_context()
               IS DISTINCT FROM TRUE
            THEN
                RAISE EXCEPTION
                    'Invalid tenant context'
                    USING ERRCODE = '42501';
            END IF;


            /*
             * 3.2 Resolve actor and tenant.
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
                    'Missing signed context values'
                    USING ERRCODE = '42501';
            END IF;


            IF v_context_tenant_id <> NEW.tenant_id
            THEN
                RAISE EXCEPTION
                    'Tenant context mismatch'
                    USING ERRCODE = '42501';
            END IF;


            /*
             * 3.3 Validate active actor account.
             */

            IF NOT EXISTS (
                SELECT 1
                FROM public.users u
                WHERE u.id = v_context_user_id
                  AND u.is_active = TRUE
            ) THEN
                RAISE EXCEPTION
                    'Actor account is inactive or missing'
                    USING ERRCODE = '42501';
            END IF;


            /*
             * 3.4 Validate actor membership.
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


            v_actor_user_id := v_context_user_id;


            /*
             * 3.5 INSERT event.
             */

            IF TG_OP = 'INSERT' THEN

                IF NEW.invited_by IS DISTINCT FROM
                   v_actor_user_id
                THEN
                    RAISE EXCEPTION
                        'Invitation actor mismatch'
                        USING ERRCODE = '42501';
                END IF;

                IF NEW.status <> 'INVITED'
                   OR NEW.invited_at IS NULL
                THEN
                    RAISE EXCEPTION
                        'Invalid initial invitation state'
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
             * 3.6 UPDATE event.
             */

            IF TG_OP = 'UPDATE' THEN

                /*
                 * Immutable membership identity.
                 */

                IF OLD.id IS DISTINCT FROM NEW.id
                   OR OLD.tenant_id IS DISTINCT FROM NEW.tenant_id
                   OR OLD.user_id IS DISTINCT FROM NEW.user_id
                THEN
                    RAISE EXCEPTION
                        'Membership identity cannot be changed'
                        USING ERRCODE = '23514';
                END IF;


                /*
                 * invited_by may only be changed
                 * to the currently authenticated actor.
                 */

                IF OLD.invited_by IS DISTINCT FROM NEW.invited_by
                   AND NEW.invited_by IS DISTINCT FROM
                       v_actor_user_id
                THEN
                    RAISE EXCEPTION
                        'Invalid invited_by modification'
                        USING ERRCODE = '42501';
                END IF;


                /*
                 * Record status transitions.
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
                                'Unsupported membership status transition'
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
                 * Record role changes independently.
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
         * 4. Ensure secure ownership and execution privileges.
         */

        GRANT CREATE
        ON SCHEMA public
        TO aprm_rls_validator;

        ALTER FUNCTION
            public.aprm_record_membership_event()
        OWNER TO aprm_rls_validator;

        REVOKE CREATE
        ON SCHEMA public
        FROM aprm_rls_validator;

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

        /*
         * 1. Restore Migration32 event constraint.
         */

        ALTER TABLE public.tenant_membership_events
            DROP CONSTRAINT
                chk_membership_events_type;

        /*
         * Rollback is intentionally blocked if newer event
         * types have already been recorded.
         */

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
                    'Cannot rollback Migration33: newer event types exist';
            END IF;

        END;
        $$;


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


        /*
         * 2. Restore Migration32 trigger function.
         */

        CREATE OR REPLACE FUNCTION
            public.aprm_record_membership_event()

        RETURNS trigger

        LANGUAGE plpgsql

        SECURITY DEFINER

        SET search_path = pg_catalog, pg_temp

        AS $function$

        DECLARE

            v_actor_user_id uuid;
            v_context_user_id uuid;
            v_context_tenant_id uuid;

        BEGIN

            IF public.aprm_is_valid_tenant_context()
               IS DISTINCT FROM TRUE
            THEN
                RAISE EXCEPTION
                    'Invalid tenant context'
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
               OR v_context_tenant_id <> NEW.tenant_id
            THEN
                RAISE EXCEPTION
                    'Invalid tenant context values'
                    USING ERRCODE = '42501';
            END IF;


            IF NOT EXISTS (
                SELECT 1
                FROM public.users u
                WHERE u.id = v_context_user_id
                  AND u.is_active = TRUE
            ) THEN
                RAISE EXCEPTION
                    'Inactive actor'
                    USING ERRCODE = '42501';
            END IF;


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
                    'Actor has no active membership'
                    USING ERRCODE = '42501';
            END IF;


            v_actor_user_id := v_context_user_id;


            IF TG_OP = 'INSERT' THEN

                IF NEW.invited_by IS DISTINCT FROM
                   v_actor_user_id
                   OR NEW.status <> 'INVITED'
                   OR NEW.invited_at IS NULL
                THEN
                    RAISE EXCEPTION
                        'Invalid initial invitation'
                        USING ERRCODE = '42501';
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


            IF TG_OP = 'UPDATE' THEN

                IF OLD.id IS DISTINCT FROM NEW.id
                   OR OLD.tenant_id IS DISTINCT FROM NEW.tenant_id
                   OR OLD.user_id IS DISTINCT FROM NEW.user_id
                THEN
                    RAISE EXCEPTION
                        'Membership identity cannot be changed'
                        USING ERRCODE = '23514';
                END IF;


                IF OLD.invited_by IS DISTINCT FROM NEW.invited_by
                   AND NEW.invited_by IS DISTINCT FROM
                       v_actor_user_id
                THEN
                    RAISE EXCEPTION
                        'Invalid invited_by modification'
                        USING ERRCODE = '42501';
                END IF;


                IF OLD.status IS DISTINCT FROM NEW.status THEN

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
                        CASE
                            WHEN NEW.status = 'ACTIVE'
                                THEN 'ACTIVATED'
                            WHEN NEW.status = 'SUSPENDED'
                                THEN 'SUSPENDED'
                            WHEN NEW.status = 'REVOKED'
                                THEN 'REVOKED'
                            WHEN NEW.status = 'INVITED'
                                THEN 'INVITED'
                        END,
                        OLD.status,
                        NEW.status,
                        OLD.role_code,
                        NEW.role_code,
                        CURRENT_TIMESTAMP,
                        '{}'::jsonb
                    );

                END IF;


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


        GRANT CREATE
        ON SCHEMA public
        TO aprm_rls_validator;

        ALTER FUNCTION
            public.aprm_record_membership_event()
        OWNER TO aprm_rls_validator;

        REVOKE CREATE
        ON SCHEMA public
        FROM aprm_rls_validator;

        REVOKE ALL
        ON FUNCTION public.aprm_record_membership_event()
        FROM PUBLIC;

        REVOKE ALL
        ON FUNCTION public.aprm_record_membership_event()
        FROM risk_raymand;

        SQL);
    }
};

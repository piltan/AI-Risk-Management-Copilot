
<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    public function up(): void
    {
        DB::unprepared(<<<'SQL'

        /*
         * 1. Preflight checks.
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
                FROM pg_roles
                WHERE rolname = 'aprm_rls_validator'
                  AND rolcanlogin = FALSE
                  AND rolbypassrls = TRUE
                  AND rolsuper = FALSE
            ) THEN
                RAISE EXCEPTION
                    'Invalid aprm_rls_validator role configuration';
            END IF;
        END;
        $$;


        /*
         * 2. Replace membership event trigger function.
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
            v_context_user_id uuid;
            v_context_tenant_id uuid;
            v_event_type text;

        BEGIN

            /*
             * 2.1 Validate signed tenant context.
             */

            IF public.aprm_is_valid_tenant_context()
               IS DISTINCT FROM TRUE
            THEN
                RAISE EXCEPTION
                    'Invalid tenant context for membership event'
                    USING ERRCODE = '42501';
            END IF;


            /*
             * 2.2 Resolve authenticated actor and tenant.
             */

            v_context_user_id :=
                NULLIF(
                    current_setting('app.user_id', TRUE),
                    ''
                )::uuid;

            v_context_tenant_id :=
                NULLIF(
                    current_setting('app.tenant_id', TRUE),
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
                    'Membership event tenant context mismatch'
                    USING ERRCODE = '42501';
            END IF;


            /*
             * 2.3 INSERT: initial invitation.
             */

            IF TG_OP = 'INSERT' THEN

                v_actor_user_id := v_context_user_id;

                IF NEW.invited_by IS NULL
                   OR NEW.invited_by <> v_actor_user_id
                THEN
                    RAISE EXCEPTION
                        'Invitation actor does not match authenticated actor'
                        USING ERRCODE = '42501';
                END IF;


                IF NEW.status <> 'INVITED'
                THEN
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
             * 2.4 UPDATE: protect membership identity.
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


                /*
                 * invited_by may only be changed
                 * to the authenticated actor.
                 */

                IF OLD.invited_by IS DISTINCT FROM NEW.invited_by
                   AND (
                       NEW.invited_by IS NULL
                       OR NEW.invited_by <> v_actor_user_id
                   )
                THEN
                    RAISE EXCEPTION
                        'Invalid invitation actor modification'
                        USING ERRCODE = '42501';
                END IF;


                /*
                 * 2.5 Status transition events.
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
                 * 2.6 Role changes are independent events.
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
         * 3. Secure function ownership and privileges.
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

        /*
         * Restore the Migration 33 trigger function.
         *
         * This rollback intentionally restores the previous
         * implementation and its known limitations.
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


        ALTER FUNCTION public.aprm_record_membership_event()
        OWNER TO aprm_rls_validator;

        REVOKE ALL
        ON FUNCTION public.aprm_record_membership_event()
        FROM PUBLIC;

        SQL);
    }
};

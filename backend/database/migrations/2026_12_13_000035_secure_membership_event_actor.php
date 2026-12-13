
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
        DECLARE
            v_trigger_count integer;
            v_event_constraint text;
        BEGIN

            IF NOT EXISTS (
                SELECT 1
                FROM pg_roles
                WHERE rolname = 'risk_raymand'
                  AND rolcanlogin = TRUE
                  AND rolsuper = FALSE
                  AND rolbypassrls = FALSE
            ) THEN
                RAISE EXCEPTION
                    'Invalid risk_raymand role configuration';
            END IF;

            IF NOT EXISTS (
                SELECT 1
                FROM pg_roles
                WHERE rolname = 'aprm_rls_validator'
                  AND rolcanlogin = FALSE
                  AND rolsuper = FALSE
                  AND rolbypassrls = TRUE
            ) THEN
                RAISE EXCEPTION
                    'Invalid aprm_rls_validator role configuration';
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
                    'Required membership event tables are missing';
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
                    'Membership event function is missing';
            END IF;

            /*
             * Exactly one valid enabled AFTER ROW
             * INSERT OR UPDATE trigger must exist.
             */

            SELECT COUNT(*)
            INTO v_trigger_count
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
              AND t.tgenabled <> 'D'
              AND (t.tgtype & 1) = 1
              AND (t.tgtype & 2) = 0
              AND (t.tgtype & 4) = 4
              AND (t.tgtype & 8) = 0
              AND (t.tgtype & 16) = 16
              AND (t.tgtype & 32) = 0
              AND (t.tgtype & 64) = 0;

            IF v_trigger_count <> 1 THEN
                RAISE EXCEPTION
                    'Expected exactly one enabled AFTER ROW INSERT OR UPDATE trigger; found %',
                    v_trigger_count;
            END IF;


            /*
             * Validate event constraint.
             */

            SELECT pg_catalog.pg_get_constraintdef(oid)
            INTO v_event_constraint
            FROM pg_constraint
            WHERE conrelid =
                'public.tenant_membership_events'::regclass
              AND conname =
                'chk_membership_events_type';

            IF v_event_constraint IS NULL THEN
                RAISE EXCEPTION
                    'Membership event type constraint is missing';
            END IF;

            IF v_event_constraint NOT LIKE '%REINVITED%'
               OR v_event_constraint NOT LIKE '%REACTIVATED%'
            THEN
                RAISE EXCEPTION
                    'Migration33 event types are not available';
            END IF;


            /*
             * Validate required columns.
             */

            IF NOT EXISTS (
                SELECT 1
                FROM information_schema.columns
                WHERE table_schema = 'public'
                  AND table_name = 'tenant_user_memberships'
                  AND column_name = 'invited_at'
            ) THEN
                RAISE EXCEPTION
                    'tenant_user_memberships.invited_at is missing';
            END IF;

            IF NOT EXISTS (
                SELECT 1
                FROM information_schema.columns
                WHERE table_schema = 'public'
                  AND table_name = 'tenant_user_memberships'
                  AND column_name = 'invited_by'
            ) THEN
                RAISE EXCEPTION
                    'tenant_user_memberships.invited_by is missing';
            END IF;

            IF NOT EXISTS (
                SELECT 1
                FROM information_schema.columns
                WHERE table_schema = 'public'
                  AND table_name = 'users'
                  AND column_name = 'is_active'
            ) THEN
                RAISE EXCEPTION
                    'users.is_active is missing';
            END IF;


            /*
             * Prevent direct or indirect role membership.
             */

            IF EXISTS (
                WITH RECURSIVE role_tree(role_oid) AS (

                    SELECT r.oid
                    FROM pg_roles r
                    WHERE r.rolname = 'risk_raymand'

                    UNION

                    SELECT m.roleid
                    FROM pg_auth_members m
                    JOIN role_tree rt
                      ON m.member = rt.role_oid

                )
                SELECT 1
                FROM role_tree rt
                JOIN pg_roles r
                  ON r.oid = rt.role_oid
                WHERE r.rolname = 'aprm_rls_validator'
            ) THEN
                RAISE EXCEPTION
                    'risk_raymand must not inherit aprm_rls_validator';
            END IF;

        END;
        $$;


        /*
         * 2. Minimum validator privileges.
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
         * 3. Replace membership event trigger function.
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
             * 3.1 Validate signed context.
             */

            IF public.aprm_is_valid_tenant_context()
               IS DISTINCT FROM TRUE
            THEN
                RAISE EXCEPTION
                    'Invalid signed tenant context'
                    USING ERRCODE = '42501';
            END IF;


            /*
             * 3.2 Read signed context values.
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
                    'Missing tenant context values'
                    USING ERRCODE = '42501';
            END IF;


            IF v_context_tenant_id <> NEW.tenant_id
            THEN
                RAISE EXCEPTION
                    'Tenant context does not match membership'
                    USING ERRCODE = '42501';
            END IF;


            v_actor_user_id := v_context_user_id;


            /*
             * 3.3 Validate actor account.
             */

            IF NOT EXISTS (
                SELECT 1
                FROM public.users u
                WHERE u.id = v_actor_user_id
                  AND u.is_active = TRUE
            ) THEN
                RAISE EXCEPTION
                    'Actor account is inactive or missing'
                    USING ERRCODE = '42501';
            END IF;


            /*
             * 3.4 Validate active actor membership.
             */

            IF NOT EXISTS (
                SELECT 1
                FROM public.tenant_user_memberships m
                WHERE m.tenant_id = v_context_tenant_id
                  AND m.user_id = v_actor_user_id
                  AND m.status = 'ACTIVE'
                  AND (
                      m.expires_at IS NULL
                      OR m.expires_at > CURRENT_TIMESTAMP
                  )
            ) THEN
                RAISE EXCEPTION
                    'Actor does not have an active tenant membership'
                    USING ERRCODE = '42501';
            END IF;


            /*
             * 3.5 INSERT: initial invitation.
             */

            IF TG_OP = 'INSERT' THEN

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
                        'New membership must have valid invitation state'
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
                    pg_catalog.gen_random_uuid(),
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
             * 3.6 UPDATE: protect membership identity.
             */

            IF TG_OP = 'UPDATE' THEN

                IF OLD.id IS DISTINCT FROM NEW.id
                   OR OLD.tenant_id IS DISTINCT FROM NEW.tenant_id
                   OR OLD.user_id IS DISTINCT FROM NEW.user_id
                THEN
                    RAISE EXCEPTION
                        'Membership identity fields are immutable'
                        USING ERRCODE = '23514';
                END IF;


                /*
                 * invited_by can only be changed to
                 * the currently authenticated actor.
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
                 * 3.7 Record status transitions.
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
                        pg_catalog.gen_random_uuid(),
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
                 * 3.8 Record role changes separately.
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
                        pg_catalog.gen_random_uuid(),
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
         * 4. Set secure function ownership.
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


        /*
         * 5. Restrict direct function execution.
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

        /*
         * Restore Migration33 trigger function.
         *
         * Migration35 does not modify the event constraint.
         * It only restores the previous function implementation.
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

            IF public.aprm_is_valid_tenant_context()
               IS DISTINCT FROM TRUE
            THEN
                RAISE EXCEPTION
                    'Invalid signed tenant context'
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
                    pg_catalog.gen_random_uuid(),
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
                        'Membership identity fields are immutable'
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

                    CASE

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
                        pg_catalog.gen_random_uuid(),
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
                        pg_catalog.gen_random_uuid(),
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

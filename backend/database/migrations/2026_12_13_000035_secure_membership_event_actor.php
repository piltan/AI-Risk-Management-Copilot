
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


            IF to_regclass(
                'public.users'
            ) IS NULL THEN
                RAISE EXCEPTION
                    'users table is missing';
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


            /*
             * Verify active INSERT/UPDATE trigger.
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
         * 2. Minimum required privileges.
         */

        GRANT USAGE
        ON SCHEMA public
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
             * 3.1 Validate signed tenant context.
             */

            IF public.aprm_is_valid_tenant_context()
               IS DISTINCT FROM TRUE
            THEN
                RAISE EXCEPTION
                    'Invalid tenant context for membership event'
                    USING ERRCODE = '42501';
            END IF;


            /*
             * 3.2 Resolve authenticated actor and tenant.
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
                    'Membership event tenant context mismatch'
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
                    'Authenticated actor is inactive or missing'
                    USING ERRCODE = '42501';

            END IF;


            /*
             * 3.4 Validate active actor membership.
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
                    'Authenticated actor has no active tenant membership'
                    USING ERRCODE = '42501';

            END IF;


            /*
             * 3.5 INSERT: initial invitation.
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
             * 3.6 UPDATE: protect membership identity.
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
                 * invited_by may only change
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
                 * 3.7 Status transition events.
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
                 * 3.8 Role changes are independent events.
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
         * 4. Secure ownership and privileges.
         */

        ALTER FUNCTION public.aprm_record_membership_event()
        OWNER TO aprm_rls_validator;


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
         * Restore Migration 33 implementation.
         *
         * This rollback removes the additional
         * actor-validation and identity-protection
         * controls introduced by Migration 35.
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
                    current_setting(
                        'app.tenant_id',
                        TRUE
                    ),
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
                    current_setting(
                        'app.user_id',
                        TRUE
                    ),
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

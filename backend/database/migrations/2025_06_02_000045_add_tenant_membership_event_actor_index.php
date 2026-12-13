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
                    'tenant_membership_events table does not exist.';
            END IF;

            IF NOT EXISTS (
                SELECT 1
                FROM information_schema.columns
                WHERE table_schema = 'public'
                  AND table_name = 'tenant_membership_events'
                  AND column_name = 'actor_user_id'
            ) THEN
                RAISE EXCEPTION
                    'tenant_membership_events.actor_user_id is missing.';
            END IF;

            IF NOT EXISTS (
                SELECT 1
                FROM information_schema.columns
                WHERE table_schema = 'public'
                  AND table_name = 'tenant_membership_events'
                  AND column_name = 'event_type'
            ) THEN
                RAISE EXCEPTION
                    'tenant_membership_events.event_type is missing.';
            END IF;
        END
        $$;
        SQL);

        DB::statement(<<<'SQL'
            CREATE INDEX IF NOT EXISTS
                idx_tenant_membership_events_actor_created
            ON public.tenant_membership_events (
                tenant_id,
                actor_user_id,
                created_at DESC
            );
        SQL);

        DB::statement(<<<'SQL'
            CREATE INDEX IF NOT EXISTS
                idx_tenant_membership_events_type_created
            ON public.tenant_membership_events (
                tenant_id,
                event_type,
                created_at DESC
            );
        SQL);
    }

    public function down(): void
    {
        DB::statement(<<<'SQL'
            DROP INDEX IF EXISTS
                public.idx_tenant_membership_events_type_created;
        SQL);

        DB::statement(<<<'SQL'
            DROP INDEX IF EXISTS
                public.idx_tenant_membership_events_actor_created;
        SQL);
    }
};

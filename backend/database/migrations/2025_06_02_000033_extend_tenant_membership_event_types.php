
<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    private const TABLE =
        'public.tenant_membership_events';

    private const CONSTRAINT =
        'chk_membership_events_type';

    public function up(): void
    {
        DB::unprepared(<<<'SQL'
        DO $$
        BEGIN
            IF current_schema() <> 'public' THEN
                RAISE EXCEPTION
                    'Migration 33 must run in public schema';
            END IF;

            IF to_regclass(
                'public.tenant_membership_events'
            ) IS NULL THEN
                RAISE EXCEPTION
                    'tenant_membership_events table is missing';
            END IF;

            IF NOT EXISTS (
                SELECT 1
                FROM pg_constraint
                WHERE conrelid =
                    'public.tenant_membership_events'::regclass
                  AND conname =
                    'chk_membership_events_type'
                  AND contype = 'c'
            ) THEN
                RAISE EXCEPTION
                    'Membership event type constraint is missing';
            END IF;
        END
        $$;
        SQL);

        DB::statement(
            'ALTER TABLE ' . self::TABLE .
            ' DROP CONSTRAINT ' . self::CONSTRAINT
        );

        DB::statement(<<<'SQL'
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
        )
        SQL);
    }

    public function down(): void
    {
        DB::unprepared(<<<'SQL'
        DO $$
        BEGIN
            IF current_schema() <> 'public' THEN
                RAISE EXCEPTION
                    'Migration 33 rollback must run in public schema';
            END IF;

            IF to_regclass(
                'public.tenant_membership_events'
            ) IS NULL THEN
                RAISE EXCEPTION
                    'tenant_membership_events table is missing';
            END IF;

            IF EXISTS (
                SELECT 1
                FROM public.tenant_membership_events
                WHERE event_type IN (
                    'REINVITED',
                    'REACTIVATED'
                )
            ) THEN
                RAISE EXCEPTION
                    'Rollback blocked: new event types already exist in event history';
            END IF;
        END
        $$;
        SQL);

        DB::statement(
            'ALTER TABLE ' . self::TABLE .
            ' DROP CONSTRAINT ' . self::CONSTRAINT
        );

        DB::statement(<<<'SQL'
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
        )
        SQL);
    }
};

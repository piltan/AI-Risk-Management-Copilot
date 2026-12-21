
<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('corrective_action_histories', function (Blueprint $table) {
            $table->uuid('id')->primary();

            $table->uuid('tenant_id');
            $table->uuid('corrective_action_id');

            $table->string('event_type', 100);

            $table->uuid('actor_user_id')->nullable();

            $table->jsonb('old_values')
                ->default(DB::raw("'{}'::jsonb"));

            $table->jsonb('new_values')
                ->default(DB::raw("'{}'::jsonb"));

            $table->text('description')->nullable();

            $table->jsonb('metadata')
                ->default(DB::raw("'{}'::jsonb"));

            $table->timestampTz('occurred_at');

            $table->timestampsTz();

            $table->foreign('corrective_action_id')
                ->references('id')
                ->on('corrective_actions')
                ->cascadeOnDelete();

            $table->index(
                ['tenant_id', 'corrective_action_id', 'occurred_at'],
                'corrective_action_histories_action_time_idx'
            );

            $table->index(
                ['tenant_id', 'event_type'],
                'corrective_action_histories_event_idx'
            );

            $table->index(
                ['tenant_id', 'actor_user_id'],
                'corrective_action_histories_actor_idx'
            );
        });

        DB::statement(
            'ALTER TABLE corrective_action_histories ENABLE ROW LEVEL SECURITY'
        );

        DB::statement(
            'ALTER TABLE corrective_action_histories FORCE ROW LEVEL SECURITY'
        );
    }

    public function down(): void
    {
        Schema::dropIfExists('corrective_action_histories');
    }
};

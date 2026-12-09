
<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('risks', function (Blueprint $table) {
            $table->uuid('id')->primary();

            // Tenant ownership
            $table->uuid('tenant_id');

            // Risk identification
            $table->string('code', 100);
            $table->string('title', 255);
            $table->text('description')->nullable();

            // Risk classification
            $table->string('category_code', 100)->nullable();
            $table->string('source', 100)->nullable();

            // Risk statement components
            $table->text('cause')->nullable();
            $table->text('event')->nullable();
            $table->text('consequence')->nullable();

            // Risk lifecycle
            $table->string('status', 30)->default('OPEN');

            // Ownership
            $table->uuid('owner_user_id')->nullable();
            $table->uuid('created_by')->nullable();

            // Dates
            $table->timestampTz('identified_at')->nullable();
            $table->timestampTz('next_review_at')->nullable();

            // Additional information
            $table->jsonb('metadata')->nullable();

            $table->timestamps();

            // Required for composite foreign keys
            $table->unique(
                ['tenant_id', 'id'],
                'uq_risks_tenant_id'
            );

            // Risk code must be unique within each tenant
            $table->unique(
                ['tenant_id', 'code'],
                'uq_risks_tenant_code'
            );

            // Indexes
            $table->index(
                ['tenant_id', 'status'],
                'idx_risks_tenant_status'
            );

            $table->index(
                ['tenant_id', 'category_code'],
                'idx_risks_tenant_category'
            );

            $table->index(
                ['tenant_id', 'owner_user_id'],
                'idx_risks_tenant_owner'
            );

            // Foreign keys
            $table->foreign('tenant_id')
                ->references('id')
                ->on('tenants')
                ->restrictOnDelete();

            $table->foreign('owner_user_id')
                ->references('id')
                ->on('users')
                ->nullOnDelete();

            $table->foreign('created_by')
                ->references('id')
                ->on('users')
                ->nullOnDelete();
        });

        DB::statement("
            ALTER TABLE risks
            ADD CONSTRAINT chk_risks_status
            CHECK (
                status IN (
                    'DRAFT',
                    'OPEN',
                    'UNDER_TREATMENT',
                    'ACCEPTED',
                    'CLOSED',
                    'ARCHIVED'
                )
            )
        ");

        DB::statement("
            ALTER TABLE risks
            ADD CONSTRAINT chk_risks_code_not_empty
            CHECK (length(trim(code)) > 0)
        ");

        DB::statement("
            ALTER TABLE risks
            ADD CONSTRAINT chk_risks_title_not_empty
            CHECK (length(trim(title)) > 0)
        ");

        DB::statement("
            ALTER TABLE risks
            ADD CONSTRAINT chk_risks_review_date
            CHECK (
                next_review_at IS NULL
                OR identified_at IS NULL
                OR next_review_at >= identified_at
            )
        ");
    }

    public function down(): void
    {
        Schema::dropIfExists('risks');
    }
};


<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('tenants', function (Blueprint $table) {
            $table->uuid('id')->primary();

            $table->string('name', 200);
            $table->string('slug', 100)->unique();

            $table->string('legal_name', 255)->nullable();

            $table->string('status', 30)->default('ACTIVE');

            $table->string('timezone', 100)->default('UTC');
            $table->string('locale', 10)->default('en');

            $table->jsonb('settings')->nullable();

            $table->uuid('created_by')->nullable();

            $table->timestamps();

            $table->index(
                ['status'],
                'idx_tenants_status'
            );

            $table->foreign('created_by')
                ->references('id')
                ->on('users')
                ->nullOnDelete();
        });

        DB::statement("
            ALTER TABLE tenants
            ADD CONSTRAINT chk_tenants_status
            CHECK (
                status IN (
                    'ACTIVE',
                    'SUSPENDED',
                    'ARCHIVED'
                )
            )
        ");

        DB::statement("
            ALTER TABLE tenants
            ADD CONSTRAINT chk_tenants_slug_format
            CHECK (
                slug ~ '^[a-z0-9]+(-[a-z0-9]+)*$'
            )
        ");
    }

    public function down(): void
    {
        Schema::dropIfExists('tenants');
    }
};

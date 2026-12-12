
<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('permissions', function (Blueprint $table) {

            $table->uuid('id')->primary();

            // Unique permission identifier
            $table->string('code', 100)->unique();

            // Permission module
            $table->string('module', 50);

            // Display information
            $table->string('name', 150);
            $table->text('description')->nullable();

            // System-managed permission
            $table->boolean('is_system')->default(true);

            $table->timestamps();

            // Indexes
            $table->index(
                'module',
                'idx_permissions_module'
            );

            $table->index(
                ['module', 'code'],
                'idx_permissions_module_code'
            );
        });

        DB::statement("
            ALTER TABLE permissions
            ADD CONSTRAINT chk_permissions_code
            CHECK (
                code ~ '^[a-z][a-z0-9]*(\\.[a-z][a-z0-9_]*)+$'
            )
        ");

        DB::statement("
            ALTER TABLE permissions
            ADD CONSTRAINT chk_permissions_module
            CHECK (
                module ~ '^[a-z][a-z0-9_]{1,49}$'
            )
        ");
    }

    public function down(): void
    {
        Schema::dropIfExists('permissions');
    }
};

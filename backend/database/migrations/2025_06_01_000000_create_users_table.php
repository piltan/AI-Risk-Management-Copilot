
<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('users', function (Blueprint $table) {

            // Primary Key
            $table->uuid('id')->primary();

            // Basic Information
            $table->string('name', 150);

            // Authentication Identifiers
            $table->string('email', 255)->nullable();
            $table->string('phone', 20)->nullable();

            // Verification
            $table->timestampTz('email_verified_at')->nullable();
            $table->timestampTz('phone_verified_at')->nullable();

            // Preferred Login Channel
            $table->string('preferred_login_method', 10)
                ->nullable();

            // Authentication
            $table->string('password');

            // Account Status
            $table->boolean('is_active')->default(true);

            // Remember Me
            $table->rememberToken();

            // Timestamps
            $table->timestampsTz();

        });

        // Case-insensitive unique email
        DB::statement("
            CREATE UNIQUE INDEX users_email_lower_unique
            ON users (LOWER(email))
            WHERE email IS NOT NULL
        ");

        // Unique phone number
        DB::statement("
            CREATE UNIQUE INDEX users_phone_unique
            ON users (phone)
            WHERE phone IS NOT NULL
        ");

        // At least one authentication identifier is required
        DB::statement("
            ALTER TABLE users
            ADD CONSTRAINT chk_users_auth_identifier
            CHECK (
                email IS NOT NULL
                OR phone IS NOT NULL
            )
        ");

        // Preferred login method validation
        DB::statement("
            ALTER TABLE users
            ADD CONSTRAINT chk_users_preferred_login_method
            CHECK (
                preferred_login_method IS NULL
                OR (
                    preferred_login_method = 'EMAIL'
                    AND email IS NOT NULL
                )
                OR (
                    preferred_login_method = 'PHONE'
                    AND phone IS NOT NULL
                )
            )
        ");

        // Phone format: international E.164
        DB::statement("
            ALTER TABLE users
            ADD CONSTRAINT chk_users_phone_format
            CHECK (
                phone IS NULL
                OR phone ~ '^\\+[1-9][0-9]{7,14}$'
            )
        ");

    }

    public function down(): void
    {
        Schema::dropIfExists('users');
    }
};

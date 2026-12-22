<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Research profile (organization, department, country) and access fields
 * (role, status, last login) for STEP 04 authentication.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->string('organization', 255)->default('')->after('email');
            $table->string('department', 255)->nullable()->after('organization');
            // ISO 3166-1 alpha-2 code, e.g. "BD".
            $table->char('country', 2)->default('')->after('department');

            // App\Enums\UserRole / UserStatus. Never mass assignable.
            $table->string('role', 32)->default('researcher')->after('country')->index();
            $table->string('status', 16)->default('active')->after('role')->index();

            $table->timestamp('last_login_at')->nullable()->after('remember_token');
        });
    }

    public function down(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->dropIndex(['role']);
            $table->dropIndex(['status']);
            $table->dropColumn(['organization', 'department', 'country', 'role', 'status', 'last_login_at']);
        });
    }
};

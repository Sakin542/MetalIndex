<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * STEP 06 invitations can now also invite to an organization. `role_id` stays the
 * platform role a new account gets (Viewer); an existing account keeps its own.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('user_invitations', function (Blueprint $table) {
            $table->foreignId('organization_id')->nullable()->after('role_id')->constrained('organizations')->restrictOnDelete();
            $table->string('organization_role', 30)->nullable()->after('organization_id');
            $table->foreignId('department_id')->nullable()->after('organization_role')->constrained('departments')->restrictOnDelete();
            // The organization, or 0 for a platform invitation: NULL would not count in a unique key.
            $table->unsignedBigInteger('open_scope')->default(0)->after('open_email');

            $table->unique(['open_email', 'open_scope']);
        });

        Schema::table('user_invitations', fn (Blueprint $table) => $table->dropUnique(['open_email']));
    }

    public function down(): void
    {
        Schema::table('user_invitations', function (Blueprint $table) {
            $table->unique('open_email');
        });

        Schema::table('user_invitations', function (Blueprint $table) {
            $table->dropUnique(['open_email', 'open_scope']);
            $table->dropConstrainedForeignId('organization_id');
            $table->dropConstrainedForeignId('department_id');
            $table->dropColumn(['organization_role', 'open_scope']);
        });
    }
};

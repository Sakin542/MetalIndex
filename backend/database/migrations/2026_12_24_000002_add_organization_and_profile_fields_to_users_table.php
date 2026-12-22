<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('users', function (Blueprint $table) {
            // The free text typed at registration is the user's self-reported
            // affiliation; `organization_id` (below) is the verified membership.
            $table->renameColumn('organization', 'affiliation');
        });

        Schema::table('users', function (Blueprint $table) {
            $table->foreignId('organization_id')->nullable()->after('email')
                ->constrained('organizations')->restrictOnDelete();
            $table->string('profile_photo_path', 2048)->nullable()->after('country');
            $table->softDeletes();
        });

        // Country becomes optional: store NULL instead of an empty string.
        Schema::table('users', function (Blueprint $table) {
            $table->char('country', 2)->nullable()->default(null)->change();
        });
        DB::table('users')->where('country', '')->update(['country' => null]);
    }

    public function down(): void
    {
        DB::table('users')->whereNull('country')->update(['country' => '']);
        Schema::table('users', function (Blueprint $table) {
            $table->char('country', 2)->default('')->change();
        });

        Schema::table('users', function (Blueprint $table) {
            $table->dropConstrainedForeignId('organization_id');
            $table->dropColumn('profile_photo_path');
            $table->dropSoftDeletes();
        });

        Schema::table('users', function (Blueprint $table) {
            $table->renameColumn('affiliation', 'organization');
        });
    }
};

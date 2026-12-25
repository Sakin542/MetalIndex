<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /** STEP 05 name => STEP 06 name. Renamed in place, so role assignments are kept. */
    private const RENAMED = [
        'users.create' => 'users.invite',
        'users.delete' => 'users.deactivate',
        'roles.manage' => 'roles.update',
        'audit.view' => 'activity_logs.view',
    ];

    public function up(): void
    {
        Schema::table('roles', function (Blueprint $table) {
            $table->boolean('is_active')->default(true)->after('description')->comment('false = retired, cannot be assigned');
            // Set once the default permissions were given; from then on only an Admin changes them.
            $table->timestamp('permissions_initialized_at')->nullable()->after('is_active');
        });

        Schema::table('permissions', function (Blueprint $table) {
            $table->boolean('is_available')->default(false)->after('description')->comment('false = feature arrives in a later step');
            $table->unsignedSmallInteger('available_in_step')->nullable()->after('is_available');
        });

        Schema::table('activity_logs', function (Blueprint $table) {
            $table->string('reason', 500)->nullable()->after('description');
        });

        foreach (self::RENAMED as $old => $new) {
            DB::table('permissions')->where('slug', $old)->update(['slug' => $new]);
        }

        // MetalIndex now has five platform roles. The two former ones stay in the
        // table as history but can no longer be assigned.
        DB::table('roles')->whereIn('slug', ['super_admin', 'reviewer'])->update(['is_active' => false]);
    }

    public function down(): void
    {
        foreach (self::RENAMED as $old => $new) {
            DB::table('permissions')->where('slug', $new)->update(['slug' => $old]);
        }

        Schema::table('activity_logs', fn (Blueprint $table) => $table->dropColumn('reason'));
        Schema::table('permissions', fn (Blueprint $table) => $table->dropColumn(['is_available', 'available_in_step']));
        Schema::table('roles', fn (Blueprint $table) => $table->dropColumn(['is_active', 'permissions_initialized_at']));
    }
};

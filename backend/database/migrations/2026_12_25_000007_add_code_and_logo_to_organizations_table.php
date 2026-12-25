<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;

/**
 * STEP 07: short code and logo, and the organization statuses active, suspended
 * and archived. The old value `inactive` becomes `suspended` (read-only).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('organizations', function (Blueprint $table) {
            // Always filled by App\Models\Organization; nullable only so existing rows can be completed below.
            $table->string('code', 20)->nullable()->after('name')->comment('Short code, e.g. DU-ENV');
            $table->string('logo_path')->nullable()->after('description')->comment('Private disk');
        });

        DB::table('organizations')->select('id', 'slug', 'status')->orderBy('id')->each(function ($row) {
            $base = substr(Str::upper(Str::slug($row->slug)) ?: 'ORG', 0, 20);
            $code = trim($base, '-');

            if (DB::table('organizations')->where('code', $code)->exists()) {
                $code = substr($base, 0, 19 - strlen((string) $row->id)).'-'.$row->id;
            }

            DB::table('organizations')->where('id', $row->id)->update([
                'code' => $code,
                'status' => $row->status === 'inactive' ? 'suspended' : $row->status,
            ]);

            if ($row->status === 'inactive') {
                DB::table('activity_logs')->insert([
                    'organization_id' => $row->id,
                    'action' => 'organization_suspended',
                    'module' => 'organizations',
                    'description' => 'Status "inactive" was renamed to "suspended" by the STEP 07 migration',
                    'subject_type' => 'organization',
                    'subject_id' => $row->id,
                    'old_values' => json_encode(['status' => 'inactive']),
                    'new_values' => json_encode(['status' => 'suspended']),
                    'created_at' => now(),
                ]);
            }
        });

        Schema::table('organizations', fn (Blueprint $table) => $table->unique('code'));
    }

    public function down(): void
    {
        DB::table('organizations')->where('status', 'suspended')->update(['status' => 'inactive']);

        Schema::table('organizations', function (Blueprint $table) {
            $table->dropUnique(['code']);
            $table->dropColumn(['code', 'logo_path']);
        });
    }
};

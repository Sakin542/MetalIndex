<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Chromium VI gets its own entry beside the existing one, which is total chromium. Only the
 * name of the old entry changes: it keeps its ID, and no result, limit or project is moved.
 * A new installation gets both from HeavyMetalSeeder.
 */
return new class extends Migration
{
    public function up(): void
    {
        $this->symbol(8, 'Chemical symbol, e.g. Pb; CrVI for chromium VI');

        $chromium = DB::table('heavy_metals')->where('symbol', 'Cr')->first();
        if ($chromium === null) {
            return;
        }
        DB::table('heavy_metals')->where('id', $chromium->id)->where('name', 'Chromium')->update(['name' => 'Chromium (total)', 'updated_at' => now()]);
        // atomic_number is unique and belongs to the element, so it stays empty here.
        DB::table('heavy_metals')->insertOrIgnore([
            'symbol' => 'CrVI', 'name' => 'Chromium VI (hexavalent)', 'atomic_mass' => $chromium->atomic_mass, 'chemical_group' => $chromium->chemical_group,
            'is_active' => true, 'created_at' => now(), 'updated_at' => now(),
        ]);
    }

    /** Refused by the foreign keys when something was recorded for chromium VI. */
    public function down(): void
    {
        DB::table('heavy_metals')->where('symbol', 'CrVI')->delete();
        DB::table('heavy_metals')->where('symbol', 'Cr')->where('name', 'Chromium (total)')->update(['name' => 'Chromium']);
        $this->symbol(3, 'Chemical symbol, e.g. Pb');
    }

    private function symbol(int $length, string $comment): void
    {
        // SQLite (tests) knows no lengths.
        DB::getDriverName() === 'sqlite' || Schema::table('heavy_metals', fn (Blueprint $table) => $table->string('symbol', $length)->comment($comment)->change());
    }
};

<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * The limit of Japan is for chromium VI only, by its own note. It moves from total chromium
 * to the entry of chromium VI; value, unit, source and note stay. No other limit is touched.
 */
return new class extends Migration
{
    public function up(): void
    {
        $this->move('Cr', 'CrVI');
    }

    public function down(): void
    {
        $this->move('CrVI', 'Cr');
    }

    private function move(string $from, string $to): void
    {
        [$old, $new] = array_map(fn (string $symbol) => DB::table('heavy_metals')->where('symbol', $symbol)->value('id'), [$from, $to]);
        $standards = DB::table('standards')->whereNull('organization_id')->where('issuing_authority', 'Ministry of the Environment, Japan')->pluck('id');
        if ($old === null || $new === null) {
            return;
        }
        DB::table('standard_limits')->whereIn('standard_id', $standards)->where('heavy_metal_id', $old)->where('notes', 'Chromium(VI) only')
            ->update(['heavy_metal_id' => $new, 'updated_at' => now()]);
    }
};

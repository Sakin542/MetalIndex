<?php

namespace Database\Seeders;

use App\Models\Metal;
use Illuminate\Database\Seeder;

/**
 * The twelve metals the frontend analyses (frontend/src/data/reference.js),
 * with IUPAC standard atomic weights. Idempotent: safe to run repeatedly.
 */
class MetalSeeder extends Seeder
{
    /** @var list<array{0: string, 1: string, 2: int, 3: float}> symbol, name, atomic number, atomic weight */
    private const METALS = [
        ['Pb', 'Lead', 82, 207.2],
        ['Cd', 'Cadmium', 48, 112.414],
        ['Cr', 'Chromium', 24, 51.9961],
        ['As', 'Arsenic', 33, 74.9216],
        ['Hg', 'Mercury', 80, 200.592],
        ['Ni', 'Nickel', 28, 58.6934],
        ['Cu', 'Copper', 29, 63.546],
        ['Zn', 'Zinc', 30, 65.38],
        ['Fe', 'Iron', 26, 55.845],
        ['Mn', 'Manganese', 25, 54.938],
        ['Co', 'Cobalt', 27, 58.9332],
        ['Mo', 'Molybdenum', 42, 95.95],
    ];

    public function run(): void
    {
        foreach (self::METALS as [$symbol, $name, $atomicNumber, $atomicWeight]) {
            Metal::updateOrCreate(
                ['symbol' => $symbol],
                ['name' => $name, 'atomic_number' => $atomicNumber, 'atomic_weight' => $atomicWeight],
            );
        }
    }
}

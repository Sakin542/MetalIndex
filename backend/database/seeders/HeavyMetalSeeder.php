<?php

namespace Database\Seeders;

use App\Models\HeavyMetal;
use Illuminate\Database\Seeder;

/**
 * Initial heavy-metal catalogue. Atomic numbers and standard atomic weights
 * (IUPAC) are physical constants, not environmental thresholds.
 * Idempotent: matched on the unique chemical symbol.
 */
class HeavyMetalSeeder extends Seeder
{
    /** symbol, name, atomic number, standard atomic weight, chemical group */
    private const METALS = [
        ['Pb', 'Lead', 82, 207.2, 'Post-transition metal'],
        ['Cd', 'Cadmium', 48, 112.414, 'Transition metal'],
        ['Cr', 'Chromium (total)', 24, 51.9961, 'Transition metal'],
        // Not an element of its own: the atomic number is unique, so it stays empty.
        [HeavyMetal::CHROMIUM_VI, 'Chromium VI (hexavalent)', null, 51.9961, 'Transition metal'],
        ['As', 'Arsenic', 33, 74.9216, 'Metalloid'],
        ['Hg', 'Mercury', 80, 200.592, 'Transition metal'],
        ['Ni', 'Nickel', 28, 58.6934, 'Transition metal'],
        ['Cu', 'Copper', 29, 63.546, 'Transition metal'],
        ['Zn', 'Zinc', 30, 65.38, 'Transition metal'],
        ['Fe', 'Iron', 26, 55.845, 'Transition metal'],
        ['Mn', 'Manganese', 25, 54.938, 'Transition metal'],
        // Already in the catalogue since STEP 03; used by the background reference set.
        ['Co', 'Cobalt', 27, 58.9332, 'Transition metal'],
        ['Mo', 'Molybdenum', 42, 95.95, 'Transition metal'],
    ];

    public function run(): void
    {
        foreach (self::METALS as [$symbol, $name, $atomicNumber, $atomicMass, $group]) {
            HeavyMetal::updateOrCreate(
                ['symbol' => $symbol],
                [
                    'name' => $name,
                    'atomic_number' => $atomicNumber,
                    'atomic_mass' => $atomicMass,
                    'chemical_group' => $group,
                    'is_active' => true,
                ],
            );
        }
    }
}

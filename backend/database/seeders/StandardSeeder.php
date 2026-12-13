<?php

namespace Database\Seeders;

use App\Enums\ConcentrationUnit;
use App\Enums\EnvironmentalMedium;
use App\Enums\ReferenceType;
use App\Models\Metal;
use App\Models\Standard;
use Illuminate\Database\Seeder;

/**
 * Default reference values, identical to DEFAULT_REFERENCES in the frontend
 * (frontend/src/data/reference.js). Users will be able to edit them later.
 * Idempotent: safe to run repeatedly. Requires MetalSeeder.
 */
class StandardSeeder extends Seeder
{
    /** WHO guideline values for drinking water, mg/L. */
    private const WHO_WATER = [
        'Pb' => 0.01, 'Cd' => 0.003, 'Cr' => 0.05, 'As' => 0.01,
        'Hg' => 0.006, 'Ni' => 0.07, 'Cu' => 2,
    ];

    /** Average shale background values, mg/kg. */
    private const SHALE_BACKGROUND = [
        'Pb' => 20, 'Cd' => 0.3, 'Cr' => 90, 'As' => 13, 'Hg' => 0.4, 'Ni' => 68,
        'Cu' => 45, 'Zn' => 95, 'Fe' => 47200, 'Mn' => 850, 'Co' => 19, 'Mo' => 2.6,
    ];

    public function run(): void
    {
        $metalIds = Metal::pluck('id', 'symbol');

        foreach (self::WHO_WATER as $symbol => $value) {
            $this->upsert($metalIds[$symbol], [
                'medium' => EnvironmentalMedium::Water,
                'reference_type' => ReferenceType::Guideline,
                'authority' => 'WHO',
                'value' => $value,
                'unit' => ConcentrationUnit::MilligramPerLitre,
                'source' => 'WHO Guidelines for Drinking-water Quality, 4th edition incorporating the first and second addenda (2022)',
            ]);
        }

        foreach (self::SHALE_BACKGROUND as $symbol => $value) {
            $this->upsert($metalIds[$symbol], [
                'medium' => EnvironmentalMedium::Solid,
                'reference_type' => ReferenceType::Background,
                'authority' => 'Turekian & Wedepohl (1961)',
                'value' => $value,
                'unit' => ConcentrationUnit::MilligramPerKilogram,
                'source' => 'Turekian, K. K. & Wedepohl, K. H. (1961). Distribution of the elements in some major units of the Earth\'s crust. GSA Bulletin, 72(2), 175–192. Average shale.',
            ]);
        }
    }

    private function upsert(int $metalId, array $attributes): void
    {
        Standard::updateOrCreate(
            [
                'metal_id' => $metalId,
                'medium' => $attributes['medium'],
                'authority' => $attributes['authority'],
            ],
            $attributes,
        );
    }
}

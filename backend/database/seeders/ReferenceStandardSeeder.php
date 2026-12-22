<?php

namespace Database\Seeders;

use App\Enums\EnvironmentalMedium;
use App\Enums\StandardStatus;
use App\Enums\StandardType;
use App\Models\HeavyMetal;
use App\Models\Standard;
use App\Models\StandardLimit;
use Illuminate\Database\Seeder;

/**
 * Published reference values that MetalIndex already used in STEP 03 (and the
 * frontend's src/data/reference.js), each traceable to its source publication.
 * No value here is invented. Idempotent; requires HeavyMetalSeeder.
 *
 * Matched on authority + reference document, so it also updates the records
 * the STEP 05 data migration created from the old `standards` table.
 */
class ReferenceStandardSeeder extends Seeder
{
    private const WHO_SOURCE = 'WHO Guidelines for Drinking-water Quality, 4th edition incorporating the first and second addenda (2022)';

    private const SHALE_SOURCE = 'Turekian, K. K. & Wedepohl, K. H. (1961). Distribution of the elements in some major units of the Earth\'s crust. GSA Bulletin, 72(2), 175–192. Average shale.';

    /** Guideline values for drinking water, mg/L. */
    private const WHO_WATER = [
        'Pb' => 0.01, 'Cd' => 0.003, 'Cr' => 0.05, 'As' => 0.01,
        'Hg' => 0.006, 'Ni' => 0.07, 'Cu' => 2,
    ];

    private const WHO_NOTES = [
        'Cr' => 'Total chromium',
        'Hg' => 'Inorganic mercury',
    ];

    /** Average shale background concentrations, mg/kg. */
    private const SHALE_BACKGROUND = [
        'Pb' => 20, 'Cd' => 0.3, 'Cr' => 90, 'As' => 13, 'Hg' => 0.4, 'Ni' => 68,
        'Cu' => 45, 'Zn' => 95, 'Fe' => 47200, 'Mn' => 850, 'Co' => 19, 'Mo' => 2.6,
    ];

    public function run(): void
    {
        $metals = HeavyMetal::pluck('id', 'symbol');

        $who = Standard::updateOrCreate(
            ['issuing_authority' => 'WHO', 'reference_document' => self::WHO_SOURCE],
            [
                'name' => 'WHO Guidelines for Drinking-water Quality',
                'standard_type' => StandardType::DrinkingWater,
                'country' => null,
                'description' => 'World Health Organization guideline values for chemicals in drinking water.',
                'publication_year' => 2022,
                'version' => '4th ed. + 1st and 2nd addenda',
                'status' => StandardStatus::Active,
            ],
        );

        foreach (self::WHO_WATER as $symbol => $value) {
            $this->limit($who, $metals[$symbol], EnvironmentalMedium::Water, $value, 'mg/L', 'Guideline value', self::WHO_SOURCE, self::WHO_NOTES[$symbol] ?? null);
        }

        $shale = Standard::updateOrCreate(
            ['issuing_authority' => 'Turekian & Wedepohl (1961)', 'reference_document' => self::SHALE_SOURCE],
            [
                'name' => 'Average shale background (Turekian & Wedepohl, 1961)',
                'standard_type' => StandardType::GeochemicalBackground,
                'country' => null,
                'description' => 'Average shale concentrations, widely used as geochemical background for CF, EF and Igeo.',
                'publication_year' => 1961,
                'status' => StandardStatus::Active,
            ],
        );

        foreach (self::SHALE_BACKGROUND as $symbol => $value) {
            $this->limit($shale, $metals[$symbol], EnvironmentalMedium::Solid, $value, 'mg/kg', 'Geochemical background concentration', self::SHALE_SOURCE);
        }
    }

    private function limit(Standard $standard, int $metalId, EnvironmentalMedium $medium, float|int $value, string $unit, string $basis, string $source, ?string $notes = null): void
    {
        StandardLimit::updateOrCreate(
            [
                'standard_id' => $standard->id,
                'heavy_metal_id' => $metalId,
                'environmental_medium' => $medium,
                'sample_type' => null,
            ],
            [
                'limit_value' => $value,
                'unit' => $unit,
                'exposure_basis' => $basis,
                'source_reference' => $source,
                'notes' => $notes,
            ],
        );
    }
}

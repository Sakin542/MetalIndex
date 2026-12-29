<?php

namespace Database\Seeders;

use App\Enums\EnvironmentalMedium;
use App\Enums\StandardStatus;
use App\Enums\StandardType;
use App\Models\HeavyMetal;
use App\Models\Standard;
use App\Models\StandardLimit;
use Illuminate\Database\Seeder;
use Illuminate\Support\Arr;

/**
 * Published limits and reference values: WHO and average shale (used since
 * STEP 03, also in the frontend's src/data/reference.js), the Bangladesh
 * government, and other governments and organisations. Every value was read in
 * the document named as its source, in the unit used there.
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

    private const ECR = 'Environment Conservation Rules, 2023. Bangladesh Gazette, 5 March 2023, Schedule 2 (rule 31), ';

    private const ECR_URL = '. https://objectstorage.ap-dcc-gazipur-1.oraclecloud15.com/n/axvjbnqprylg/b/V2Ministry/o/office-doe/2024/12/9f58bea684b543a7b9ac5b0214a74b91.pdf';

    /**
     * Governments and organisations. A value is a number, [number, note], or
     * ['min' => a, 'max' => b] for a published range (the upper end is the limit).
     */
    private function published(): array
    {
        return [
            [
                'name' => 'Environment Conservation Rules 2023: drinking water',
                'issuing_authority' => 'Department of Environment, Bangladesh',
                'country' => 'BD',
                'standard_type' => StandardType::DrinkingWater,
                'description' => 'The legal limits for drinking water in Bangladesh.',
                'reference_document' => self::ECR.'part (kha): drinking water'.self::ECR_URL,
                'publication_year' => 2023,
                'medium' => EnvironmentalMedium::Water, 'unit' => 'mg/L', 'basis' => 'Legal limit',
                'values' => ['As' => 0.05, 'Cd' => 0.003, 'Cr' => [0.05, 'Total chromium'], 'Cu' => 1.5, 'Fe' => ['min' => 0.3, 'max' => 1], 'Pb' => 0.01, 'Mn' => 0.4, 'Hg' => 0.001, 'Ni' => 0.05, 'Zn' => 5],
            ],
            [
                'name' => 'Environment Conservation Rules 2023: water for fish farming',
                'issuing_authority' => 'Department of Environment, Bangladesh',
                'country' => 'BD',
                'standard_type' => StandardType::SurfaceWater,
                'description' => 'Limits for rivers, lakes and ponds in Bangladesh whose water is used for fish farming.',
                'reference_document' => self::ECR.'part (ka)(1), row 4: water for fish farming'.self::ECR_URL,
                'publication_year' => 2023,
                'medium' => EnvironmentalMedium::Water, 'unit' => 'mg/L', 'basis' => 'Legal limit',
                'values' => ['Cr' => [0.05, 'Total chromium'], 'Pb' => 0.1, 'Hg' => 0.004],
            ],
            [
                'name' => 'Environment Conservation Rules 2023: irrigation water',
                'issuing_authority' => 'Department of Environment, Bangladesh',
                'country' => 'BD',
                'standard_type' => StandardType::SurfaceWater,
                'description' => 'Limits for rivers, lakes and ponds in Bangladesh whose water is used on fields.',
                'reference_document' => self::ECR.'part (ka)(1), row 6: irrigation water'.self::ECR_URL,
                'publication_year' => 2023,
                'medium' => EnvironmentalMedium::Water, 'unit' => 'mg/L', 'basis' => 'Legal limit',
                'values' => ['Cr' => [0.1, 'Total chromium'], 'Pb' => 0.1, 'Hg' => 0.002],
            ],
            [
                'name' => 'IS 10500: Drinking Water Specification',
                'issuing_authority' => 'Bureau of Indian Standards',
                'country' => 'IN',
                'standard_type' => StandardType::DrinkingWater,
                'description' => 'Acceptable limits of the Indian drinking-water standard. A few metals may be higher where there is no other source of water.',
                'reference_document' => 'IS 10500:2012 Drinking Water, Specification (second revision), Tables 2 and 3, with Amendment No. 1 (June 2015). https://consumerhelpline.gov.in/public/assets/docs/bis/IS10500-2012.pdf',
                'publication_year' => 2012,
                'version' => '2nd revision + Amendment 1 (2015)',
                'medium' => EnvironmentalMedium::Water, 'unit' => 'mg/L', 'basis' => 'Acceptable limit',
                'values' => ['As' => 0.01, 'Cd' => 0.003, 'Cr' => [0.05, 'Total chromium'], 'Cu' => [0.05, 'Up to 1.5 without another source'], 'Fe' => 1, 'Pb' => 0.01, 'Mn' => [0.1, 'Up to 0.3 without another source'], 'Hg' => 0.001, 'Mo' => 0.07, 'Ni' => 0.02, 'Zn' => [5, 'Up to 15 without another source']],
            ],
            [
                'name' => 'EPA National Drinking Water Regulations',
                'issuing_authority' => 'US Environmental Protection Agency',
                'country' => 'US',
                'standard_type' => StandardType::DrinkingWater,
                'description' => 'Legal limits of the United States. Iron, manganese and zinc are advice about taste and colour, not law.',
                'reference_document' => 'National Primary Drinking Water Regulations (40 CFR Part 141) and Secondary Drinking Water Standards. https://www.epa.gov/ground-water-and-drinking-water/national-primary-drinking-water-regulations',
                'publication_year' => null,
                'medium' => EnvironmentalMedium::Water, 'unit' => 'mg/L', 'basis' => 'Maximum contaminant level',
                'values' => ['As' => 0.01, 'Cd' => 0.005, 'Cr' => [0.1, 'Total chromium'], 'Cu' => [1.3, 'Action level'], 'Pb' => [0.015, 'Action level'], 'Hg' => [0.002, 'Inorganic mercury'], 'Fe' => [0.3, 'Advice: taste and colour'], 'Mn' => [0.05, 'Advice: taste and colour'], 'Zn' => [5, 'Advice: taste']],
            ],
            [
                'name' => 'EU Drinking Water Directive 2020/2184',
                'issuing_authority' => 'European Union',
                'country' => 'EU',
                'standard_type' => StandardType::DrinkingWater,
                'description' => 'Limits for tap water in all countries of the European Union.',
                'reference_document' => 'Directive (EU) 2020/2184 on the quality of water intended for human consumption, Annex I, Parts B and C. https://eur-lex.europa.eu/eli/dir/2020/2184/oj/eng',
                'publication_year' => 2020,
                'medium' => EnvironmentalMedium::Water, 'unit' => 'ug/L', 'basis' => 'Parametric value',
                'values' => ['As' => 10, 'Cd' => 5, 'Cr' => [50, '0.025 mg/L from 12 January 2036'], 'Cu' => 2000, 'Pb' => [10, '0.005 mg/L from 12 January 2036'], 'Hg' => 1, 'Ni' => 20, 'Fe' => 200, 'Mn' => 50],
            ],
            [
                'name' => 'FAO water quality for agriculture',
                'issuing_authority' => 'FAO',
                'country' => null,
                'standard_type' => StandardType::WaterQuality,
                'description' => 'The most that irrigation water should contain so that crops and soil stay healthy.',
                'reference_document' => 'Ayers, R. S. & Westcot, D. W. (1985). Water quality for agriculture. FAO Irrigation and Drainage Paper 29, Rev. 1, Table 21. https://www.fao.org/4/t0234e/T0234E06.htm',
                'publication_year' => 1985,
                'version' => 'Rev. 1',
                'medium' => EnvironmentalMedium::Water, 'unit' => 'mg/L', 'basis' => 'Recommended maximum in irrigation water',
                'values' => ['As' => 0.1, 'Cd' => 0.01, 'Co' => 0.05, 'Cr' => 0.1, 'Cu' => 0.2, 'Fe' => 5, 'Mn' => 0.2, 'Mo' => 0.01, 'Ni' => 0.2, 'Pb' => 5, 'Zn' => 2],
            ],
            [
                'name' => 'FAO water quality for livestock',
                'issuing_authority' => 'FAO',
                'country' => null,
                'standard_type' => StandardType::WaterQuality,
                'description' => 'The most that drinking water for cattle, poultry and other farm animals should contain.',
                'reference_document' => 'Ayers, R. S. & Westcot, D. W. (1985). Water quality for agriculture. FAO Irrigation and Drainage Paper 29, Rev. 1, Table 30. https://www.fao.org/4/t0234e/T0234E07.htm',
                'publication_year' => 1985,
                'version' => 'Rev. 1',
                'medium' => EnvironmentalMedium::Water, 'unit' => 'mg/L', 'basis' => 'Upper limit in livestock drinking water',
                'values' => ['As' => 0.2, 'Cd' => 0.05, 'Cr' => 1, 'Co' => 1, 'Cu' => 0.5, 'Pb' => [0.1, 'Problems may begin at 0.05'], 'Mn' => [0.05, 'Value for people'], 'Hg' => 0.01, 'Zn' => 24],
            ],
            [
                'name' => 'Drinking Water Quality Standards of Japan',
                'issuing_authority' => 'Ministry of the Environment, Japan',
                'country' => 'JP',
                'standard_type' => StandardType::DrinkingWater,
                'description' => 'Legal limits for tap water in Japan. The nickel value is a target, not law.',
                'reference_document' => 'Water quality standard items and values (52 items) and target values, Ministry of the Environment, in Japanese, read in December 2026. https://www.env.go.jp/water/water_supply/kijun/kijunchi.html',
                'publication_year' => null,
                'medium' => EnvironmentalMedium::Water, 'unit' => 'mg/L', 'basis' => 'Legal limit',
                'values' => ['As' => 0.01, 'Cd' => 0.003, 'CrVI' => [0.02, 'Chromium(VI) only'], 'Cu' => 1, 'Fe' => 0.3, 'Pb' => 0.01, 'Mn' => 0.05, 'Hg' => 0.0005, 'Ni' => [0.02, 'Target, not law'], 'Zn' => 1],
            ],
            [
                'name' => 'Upper continental crust (Rudnick & Gao, 2003)',
                'issuing_authority' => 'Rudnick & Gao (2003)',
                'country' => null,
                'standard_type' => StandardType::GeochemicalBackground,
                'description' => 'Average amounts in the upper part of the Earth\'s crust, the rock that soil and river mud come from.',
                'reference_document' => 'Rudnick, R. L. & Gao, S. (2003). Composition of the continental crust. Treatise on Geochemistry, 3, 1–64. Table 3. https://doi.org/10.1016/B0-08-043751-6/03016-4',
                'publication_year' => 2003,
                'medium' => EnvironmentalMedium::Solid, 'unit' => 'mg/kg', 'basis' => 'Recommended upper crust composition',
                // Iron and manganese are published as oxides only, so they are left out.
                'values' => ['As' => 4.8, 'Cd' => 0.09, 'Co' => 17.3, 'Cr' => 92, 'Cu' => 28, 'Hg' => 0.05, 'Mo' => 1.1, 'Ni' => 47, 'Pb' => 17, 'Zn' => 67],
            ],
            [
                'name' => 'Soils of the United States (Shacklette & Boerngen, 1984)',
                'issuing_authority' => 'Shacklette & Boerngen (1984)',
                'country' => null,
                'standard_type' => StandardType::GeochemicalBackground,
                'description' => 'Average amounts in natural soils, from a US Geological Survey study across the country.',
                'reference_document' => 'Shacklette, H. T. & Boerngen, J. G. (1984). Element concentrations in soils and other surficial materials of the conterminous United States. USGS Professional Paper 1270, Table 2. https://pubs.usgs.gov/pp/1270/pdf/PP1270_508.pdf',
                'publication_year' => 1984,
                'medium' => EnvironmentalMedium::Soil, 'unit' => 'mg/kg', 'basis' => 'Geometric mean, conterminous United States',
                // Iron is published as 1.8 percent.
                'values' => ['As' => 5.2, 'Co' => 6.7, 'Cr' => 37, 'Cu' => 17, 'Fe' => 18000, 'Hg' => 0.058, 'Mn' => 330, 'Mo' => 0.59, 'Ni' => 13, 'Pb' => 16, 'Zn' => 48],
            ],
            [
                'name' => 'CCME sediment quality guidelines (freshwater)',
                'issuing_authority' => 'Canadian Council of Ministers of the Environment',
                'country' => 'CA',
                'standard_type' => StandardType::SedimentQuality,
                'description' => 'Below the guideline, river and lake mud rarely harms water life. Above the probable effect level it often does.',
                'reference_document' => 'Canadian Sediment Quality Guidelines for the Protection of Aquatic Life (1999), interim freshwater guidelines (ISQG) and probable effect levels (PEL). https://ccme.ca/en/summary-table',
                'publication_year' => 1999,
                'medium' => EnvironmentalMedium::Sediment, 'unit' => 'mg/kg', 'basis' => 'Interim sediment quality guideline (ISQG), dry weight',
                'values' => ['As' => [5.9, 'Probable effects: 17'], 'Cd' => [0.6, 'Probable effects: 3.5'], 'Cr' => [37.3, 'Probable effects: 90'], 'Cu' => [35.7, 'Probable effects: 197'], 'Pb' => [35, 'Probable effects: 91.3'], 'Hg' => [0.17, 'Probable effects: 0.486'], 'Zn' => [123, 'Probable effects: 315']],
            ],
            [
                'name' => 'CCME soil quality guidelines (farmland)',
                'issuing_authority' => 'Canadian Council of Ministers of the Environment',
                'country' => 'CA',
                'standard_type' => StandardType::SoilQuality,
                'description' => 'Amounts in farm soil that protect people, crops and animals. The lead value is provisional, and lower where people also take in lead from other sources.',
                'reference_document' => 'Canadian Soil Quality Guidelines for the Protection of Environmental and Human Health, agricultural land use (1997 to 2025, one sheet for each metal). https://ccme.ca/en/summary-table',
                'publication_year' => null,
                'medium' => EnvironmentalMedium::Soil, 'unit' => 'mg/kg', 'basis' => 'Agricultural land use, dry weight',
                'values' => ['As' => 12, 'Cd' => 1.4, 'Cr' => [64, 'Total chromium'], 'Cu' => 63, 'Pb' => [70, '61 with other lead sources'], 'Hg' => [6.6, 'Inorganic mercury'], 'Ni' => 45, 'Zn' => 250],
            ],
        ];
    }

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

        foreach ($this->published() as $entry) {
            $standard = Standard::updateOrCreate(
                Arr::only($entry, ['issuing_authority', 'reference_document']),
                Arr::except($entry, ['issuing_authority', 'reference_document', 'medium', 'unit', 'basis', 'values']) + ['status' => StandardStatus::Active],
            );
            foreach ($entry['values'] as $symbol => $value) {
                $range = isset($value['max']) ? ['minimum_value' => $value['min'], 'maximum_value' => $value['max']] : [];
                [$number, $note] = $range ? [$value['max'], null] : array_pad((array) $value, 2, null);
                $this->limit($standard, $metals[$symbol], $entry['medium'], $number, $entry['unit'], $entry['basis'], $entry['reference_document'], $note, $range);
            }
        }
    }

    private function limit(Standard $standard, int $metalId, EnvironmentalMedium $medium, float|int $value, string $unit, string $basis, string $source, ?string $notes = null, array $range = []): void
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
            ] + $range,
        );
    }
}

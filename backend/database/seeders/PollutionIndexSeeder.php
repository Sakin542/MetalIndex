<?php

namespace Database\Seeders;

use App\Enums\EnvironmentalMedium;
use App\Enums\PollutionIndexCategory;
use App\Models\PollutionIndex;
use Illuminate\Database\Seeder;

/**
 * Index catalogue: names, formulas as text and the commonly cited original
 * references. No classification thresholds and no calculation logic are
 * seeded; those belong to the index engine. Idempotent: matched on code + version.
 *
 * The research team should verify each reference against the edition it
 * follows before publishing results.
 */
class PollutionIndexSeeder extends Seeder
{
    public function run(): void
    {
        foreach ($this->indices() as $index) {
            PollutionIndex::updateOrCreate(
                ['code' => $index['code'], 'version' => '1.0'],
                [...$index, 'is_active' => true],
            );
        }
    }

    /**
     * @return list<array<string, mixed>>
     */
    private function indices(): array
    {
        return [
            [
                'code' => 'HPI',
                'name' => 'Heavy Metal Pollution Index',
                'category' => PollutionIndexCategory::WaterQuality,
                'applicable_medium' => EnvironmentalMedium::Water,
                'description' => 'Weighted rating of the combined influence of individual heavy metals on overall water quality.',
                'formula_description' => 'HPI = Σ(Wi·Qi) / ΣWi, where Wi is the unit weight of metal i (inversely proportional to its standard Si) and Qi = |Mi − Ii| / (Si − Ii) × 100 is its sub-index (Mi monitored, Ii ideal, Si standard value).',
                'methodology_reference' => 'Mohan, S. V., Nithila, P., & Reddy, S. J. (1996). Estimation of heavy metals in drinking water and development of heavy metal pollution index. Journal of Environmental Science and Health, Part A, 31(2), 283–289.',
            ],
            [
                'code' => 'HEI',
                'name' => 'Heavy Metal Evaluation Index',
                'category' => PollutionIndexCategory::WaterQuality,
                'applicable_medium' => EnvironmentalMedium::Water,
                'description' => 'Overall water quality with respect to heavy metals, as the sum of each metal\'s ratio to its maximum admissible concentration.',
                'formula_description' => 'HEI = Σ (Hc / Hmac), where Hc is the monitored value and Hmac the maximum admissible concentration of each metal.',
                'methodology_reference' => 'Edet, A. E., & Offiong, O. E. (2002). Evaluation of water quality pollution indices for heavy metal contamination monitoring. GeoJournal, 57(4), 295–304.',
            ],
            [
                'code' => 'CF',
                'name' => 'Contamination Factor',
                'category' => PollutionIndexCategory::Contamination,
                'applicable_medium' => EnvironmentalMedium::Solid,
                'description' => 'Ratio of a metal\'s concentration in the sample to its background concentration.',
                'formula_description' => 'CF = C_sample / C_background for each metal.',
                'methodology_reference' => 'Håkanson, L. (1980). An ecological risk index for aquatic pollution control: a sedimentological approach. Water Research, 14(8), 975–1001.',
            ],
            [
                'code' => 'PLI',
                'name' => 'Pollution Load Index',
                'category' => PollutionIndexCategory::Composite,
                'applicable_medium' => EnvironmentalMedium::Solid,
                'description' => 'Overall contamination of a site, combining the contamination factors of several metals.',
                'formula_description' => 'PLI = (CF1 × CF2 × … × CFn)^(1/n), the geometric mean of the contamination factors of n metals.',
                'methodology_reference' => 'Tomlinson, D. L., Wilson, J. G., Harris, C. R., & Jeffrey, D. W. (1980). Problems in the assessment of heavy-metal levels in estuaries and the formation of a pollution index. Helgoländer Meeresuntersuchungen, 33, 566–575.',
            ],
            [
                'code' => 'EF',
                'name' => 'Enrichment Factor',
                'category' => PollutionIndexCategory::Enrichment,
                'applicable_medium' => EnvironmentalMedium::Solid,
                'description' => 'Enrichment of a metal relative to a conservative reference element and its background ratio, separating anthropogenic from natural input.',
                'formula_description' => 'EF = (Cx / Cref)_sample / (Cx / Cref)_background, where Cref is a conservative reference element (e.g. Fe or Al) chosen by the study.',
                'methodology_reference' => 'Buat-Ménard, P., & Chesselet, R. (1979). Variable influences of the atmospheric flux on the trace metal chemistry of oceanic suspended matter. Earth and Planetary Science Letters, 42(3), 399–411.',
            ],
            [
                'code' => 'IGEO',
                'name' => 'Geo-accumulation Index',
                'category' => PollutionIndexCategory::Accumulation,
                'applicable_medium' => EnvironmentalMedium::Solid,
                'description' => 'Metal accumulation in soil or sediment relative to its geochemical background.',
                'formula_description' => 'Igeo = log2( Cn / (1.5 × Bn) ), where Cn is the measured concentration, Bn the geochemical background and 1.5 a factor for natural background variation.',
                'methodology_reference' => 'Müller, G. (1969). Index of geoaccumulation in sediments of the Rhine River. GeoJournal, 2(3), 108–118.',
            ],
            [
                'code' => 'NEMEROW',
                'name' => 'Nemerow Pollution Index',
                'category' => PollutionIndexCategory::Composite,
                'applicable_medium' => EnvironmentalMedium::Other,
                'description' => 'Comprehensive index that weights both the average and the maximum single-factor pollution index; used for water and soil.',
                'formula_description' => 'PN = √( (P̄² + Pmax²) / 2 ), where Pi = Ci / Si is the single-factor index of each metal, P̄ their mean and Pmax their maximum.',
                'methodology_reference' => 'Nemerow, N. L. (1974). Scientific Stream Pollution Analysis. Scripta Book Company, Washington, DC.',
            ],
            [
                'code' => 'CUSTOM',
                'name' => 'Custom Research Index',
                'category' => PollutionIndexCategory::Custom,
                'applicable_medium' => EnvironmentalMedium::Other,
                'description' => 'Placeholder for a study-specific index. Its formula, parameters and reference are recorded per analysis.',
                'formula_description' => 'Defined by the research team for each analysis and stored with the analysis version.',
                'methodology_reference' => null,
            ],
        ];
    }
}

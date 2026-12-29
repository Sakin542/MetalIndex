<?php

namespace App\Enums;

use App\Enums\Concerns\HasLabels;

/**
 * Kind of environmental sample. Each type belongs to one environmental medium.
 *
 * New samples use one of the four in OFFERED; water is always groundwater or surface water.
 * The other types only exist on samples from before STEP 14.
 */
enum SampleType: string
{
    use HasLabels;

    case DrinkingWater = 'drinking_water';
    case SurfaceWater = 'surface_water';
    case Groundwater = 'groundwater';
    case Wastewater = 'wastewater';
    case Soil = 'soil';
    case Sediment = 'sediment';
    case Other = 'other';

    public const OFFERED = [self::Groundwater, self::SurfaceWater, self::Soil, self::Sediment];

    /** Environmental medium the sample type belongs to. */
    public function medium(): EnvironmentalMedium
    {
        return match ($this) {
            self::DrinkingWater, self::SurfaceWater, self::Groundwater, self::Wastewater => EnvironmentalMedium::Water,
            self::Soil => EnvironmentalMedium::Soil,
            self::Sediment => EnvironmentalMedium::Sediment,
            self::Other => EnvironmentalMedium::Other,
        };
    }

    public function isWater(): bool
    {
        return $this->medium() === EnvironmentalMedium::Water;
    }

    /** The part of a sample ID that says the type. */
    public function code(): string
    {
        return match ($this) {
            self::Groundwater => 'GW', self::SurfaceWater => 'SW', self::Soil => 'SO', self::Sediment => 'SD',
            self::DrinkingWater => 'DW', self::Wastewater => 'WW', self::Other => 'OT',
        };
    }

    /** From where its depth can be measured; the first one is suggested. @return list<DepthReference> */
    public function depthReferences(): array
    {
        return match ($this) {
            self::Groundwater => [DepthReference::Ground, DepthReference::Water],
            self::SurfaceWater => [DepthReference::Water],
            self::Soil => [DepthReference::Ground],
            self::Sediment => [DepthReference::Bed, DepthReference::Water],
            default => DepthReference::cases(),
        };
    }

    /**
     * What is asked only for this type (column type_details). The form is built from it too.
     *
     * @return array<string, array{label: string, kind: string, options?: list<string>, unit?: string, max?: float, needs?: string}>
     */
    public function fields(): array
    {
        $choice = fn (string $label, array $options) => ['label' => $label, 'kind' => 'choice', 'options' => $options];
        $number = fn (string $label, string $unit, float $max) => ['label' => $label, 'kind' => 'number', 'unit' => $unit, 'max' => $max];
        $text = fn (string $label) => ['label' => $label, 'kind' => 'text'];

        return match ($this) {
            self::Groundwater => [
                'well_type' => $choice('Well type', ['tube_well', 'dug_well', 'monitoring_well', 'spring', 'other']),
                'well_depth_m' => $number('Well depth', 'm', 5000),
                'water_level_m' => $number('Water level below ground', 'm', 5000),
                'purged' => ['label' => 'Well purged', 'kind' => 'yes_no'],
                'purge_minutes' => [...$number('Purging time', 'min', 100000), 'needs' => 'purged'],
                'purge_volume_l' => [...$number('Purged volume', 'L', 1000000), 'needs' => 'purged'],
                'lifting_device' => $choice('Pump or bailer', ['pump', 'bailer', 'other']),
            ],
            self::SurfaceWater => [
                'water_body' => $choice('Water body', ['river', 'canal', 'lake', 'pond', 'reservoir', 'wetland', 'coastal', 'drain', 'other']),
                'flow_condition' => $choice('Flow condition', ['still', 'slow', 'moderate', 'fast', 'flood']),
                'bank_distance_m' => $number('Distance from the bank', 'm', 100000),
            ],
            self::Soil => [
                'layer' => $text('Horizon or layer'),
                'texture' => $choice('Texture', SiteType::SOIL_TEXTURES),
                'colour' => $text('Colour'),
                'moisture' => $choice('Moisture', ['dry', 'moist', 'wet', 'saturated']),
                'land_use' => $text('Land use'),
                'tool' => $choice('Tool', ['auger', 'corer', 'spade', 'trowel', 'other']),
            ],
            self::Sediment => [
                'water_depth_m' => $number('Water depth above', 'm', 12000),
                'layer' => $text('Layer'),
                'texture' => $choice('Texture', SiteType::SOIL_TEXTURES),
                'sampler_type' => $choice('Sampler', ['grab', 'core']),
            ],
            default => [],
        };
    }
}

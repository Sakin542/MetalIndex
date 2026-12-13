<?php

namespace App\Enums;

/**
 * The sample medium a standard applies to. Water samples are compared with
 * water-quality guidelines; soil and sediment with geochemical background
 * values (matches the frontend's `mediumOf()` grouping).
 */
enum EnvironmentalMedium: string
{
    case Water = 'water';
    case Solid = 'solid';

    public function label(): string
    {
        return match ($this) {
            self::Water => 'Water',
            self::Solid => 'Soil & sediment',
        };
    }

    /**
     * Units that make physical sense for this medium.
     *
     * @return list<ConcentrationUnit>
     */
    public function units(): array
    {
        return match ($this) {
            self::Water => [ConcentrationUnit::MilligramPerLitre, ConcentrationUnit::MicrogramPerLitre],
            self::Solid => [ConcentrationUnit::MilligramPerKilogram, ConcentrationUnit::MicrogramPerGram],
        };
    }

    public function allowsUnit(ConcentrationUnit $unit): bool
    {
        return in_array($unit, $this->units(), true);
    }
}

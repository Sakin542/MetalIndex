<?php

namespace App\Enums;

/**
 * Environmental medium of a sample, sampling site, standard limit or index.
 *
 * "solid" (soil and sediment together) is kept for reference values that
 * apply to both, such as crustal background concentrations.
 */
enum EnvironmentalMedium: string
{
    case Water = 'water';
    case Soil = 'soil';
    case Sediment = 'sediment';
    case Solid = 'solid';
    case Other = 'other';

    public function label(): string
    {
        return match ($this) {
            self::Water => 'Water',
            self::Soil => 'Soil',
            self::Sediment => 'Sediment',
            self::Solid => 'Soil & sediment',
            self::Other => 'Other',
        };
    }

    /**
     * Units that make sense for this medium.
     *
     * @return list<ConcentrationUnit>
     */
    public function units(): array
    {
        return match ($this) {
            self::Water => [ConcentrationUnit::MilligramPerLitre, ConcentrationUnit::MicrogramPerLitre, ConcentrationUnit::NanogramPerLitre],
            self::Soil, self::Sediment, self::Solid => [ConcentrationUnit::MilligramPerKilogram, ConcentrationUnit::MicrogramPerGram, ConcentrationUnit::MicrogramPerKilogram],
            self::Other => ConcentrationUnit::stored(),
        };
    }

    public function allowsUnit(ConcentrationUnit $unit): bool
    {
        return in_array($unit, $this->units(), true);
    }

    /** @return list<string> */
    public static function values(): array
    {
        return array_column(self::cases(), 'value');
    }
}

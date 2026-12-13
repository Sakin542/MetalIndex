<?php

namespace App\Enums;

/**
 * Units accepted for concentration values. Values are ASCII ("ug" for µg)
 * so API clients can type them; label() gives the display form.
 */
enum ConcentrationUnit: string
{
    // Water (mass per volume)
    case MilligramPerLitre = 'mg/L';
    case MicrogramPerLitre = 'ug/L';

    // Soil and sediment (mass per mass)
    case MilligramPerKilogram = 'mg/kg';
    case MicrogramPerGram = 'ug/g';

    public function label(): string
    {
        return str_replace('ug', 'µg', $this->value);
    }

    /** @return list<string> */
    public static function values(): array
    {
        return array_column(self::cases(), 'value');
    }
}

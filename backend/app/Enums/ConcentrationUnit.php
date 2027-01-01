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
    case NanogramPerLitre = 'ng/L';

    /** Only to show a value: results are reported as a mass. Needs the molar mass of the metal. */
    case MicromolePerLitre = 'umol/L';

    // Soil and sediment (mass per mass)
    case MilligramPerKilogram = 'mg/kg';
    case MicrogramPerGram = 'ug/g';
    case MicrogramPerKilogram = 'ug/kg';

    public function label(): string
    {
        return preg_replace('/^u/', 'µ', $this->value);
    }

    public function isWater(): bool
    {
        return str_ends_with($this->value, '/L');
    }

    /** Units a result or a limit can be stored in. @return list<self> */
    public static function stored(): array
    {
        return array_values(array_filter(self::cases(), fn (self $unit) => $unit !== self::MicromolePerLitre));
    }

    /** @return list<string> */
    public static function values(): array
    {
        return array_column(self::cases(), 'value');
    }
}

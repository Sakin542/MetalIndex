<?php

namespace App\Enums;

/**
 * A value measured in the water while sampling. "possible" limits refuse a typing mistake,
 * "likely" limits only ask the person to look again. They are no quality limits.
 */
enum FieldReading: string
{
    case Ph = 'ph';
    case Temperature = 'temperature';
    case Conductivity = 'conductivity';
    case DissolvedOxygen = 'dissolved_oxygen';
    case Redox = 'redox';
    case Turbidity = 'turbidity';

    /** A number with its unit. pH has none to write. */
    public static function text(float|string $value, string $unit): string
    {
        return $unit === 'pH' ? (string) $value : "{$value} {$unit}";
    }

    public function label(): string
    {
        return match ($this) {
            self::Ph => 'pH',
            self::DissolvedOxygen => 'Dissolved oxygen',
            self::Redox => 'Redox potential',
            default => ucfirst($this->value),
        };
    }

    /** @return array<string, array{possible: array{float, float}, likely: array{float, float}}> unit => limits */
    public function units(): array
    {
        $limits = fn (float $min, float $max, float $low, float $high) => ['possible' => [$min, $max], 'likely' => [$low, $high]];

        return match ($this) {
            self::Ph => ['pH' => $limits(0, 14, 4, 10)],
            self::Temperature => ['°C' => $limits(-5, 100, 0, 45)],
            self::Conductivity => ['µS/cm' => $limits(0, 500000, 5, 60000), 'mS/cm' => $limits(0, 500, 0.005, 60)],
            self::DissolvedOxygen => ['mg/L' => $limits(0, 60, 0, 20), '%' => $limits(0, 600, 0, 200)],
            self::Redox => ['mV' => $limits(-2000, 2000, -500, 900)],
            self::Turbidity => ['NTU' => $limits(0, 100000, 0, 4000)],
        };
    }

    /** @return list<string> */
    public static function values(): array
    {
        return array_column(self::cases(), 'value');
    }
}

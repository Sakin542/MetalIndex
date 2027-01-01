<?php

namespace App\Services\Units;

use App\Enums\ConcentrationUnit as Unit;
use Brick\Math\BigDecimal;
use Brick\Math\Exception\MathException;
use Brick\Math\RoundingMode;

/**
 * The one place where a concentration changes its unit. Exact decimals, never floats: a
 * mass unit to another mass unit loses nothing; to or from µmol/L 15 significant digits stay.
 *
 * Refused, whoever asks: water to or from soil and sediment, dry to or from wet weight (no
 * moisture is stored), µmol/L without a molar mass, and ppm or ppb, which mean something else
 * in each kind of sample.
 */
final class UnitConverter
{
    /** unit => how much of the base unit (mg/L or mg/kg) it is */
    private const FACTORS = ['mg/L' => '1', 'ug/L' => '0.001', 'ng/L' => '0.000001', 'mg/kg' => '1', 'ug/g' => '1', 'ug/kg' => '0.001'];

    public const BASES = ['dry' => 'dry weight', 'wet' => 'wet weight'];

    private const DIGITS = 15;

    /**
     * @param  string|null  $fromBasis  dry, wet or null when it was not recorded. Only for soil and sediment
     * @param  string|null  $molarMass  g/mol, of exactly this metal or form
     */
    public static function convert(string $value, string $from, string $to, ?string $fromBasis = null, ?string $toBasis = null, ?string $molarMass = null): string
    {
        [$a, $b] = [self::unit($from), self::unit($to)];
        $a->isWater() === $b->isWater() || throw new UnitRefused('unit_media_mismatch', "{$a->label()} is an amount in ".self::medium($a)." and {$b->label()} an amount in ".self::medium($b).'. One cannot be calculated from the other.');
        if (! $a->isWater() && $fromBasis !== $toBasis) {
            throw new UnitRefused('unit_basis_mismatch', $fromBasis === null || $toBasis === null
                ? 'It is not recorded whether this value is for dry or wet weight, so it cannot be shown as one of them.'
                : 'Dry and wet weight can only be converted with the moisture of the sample, and that is not stored.');
        }
        try {
            $number = BigDecimal::of($value);
            $molar = ($a === Unit::MicromolePerLitre) !== ($b === Unit::MicromolePerLitre);
            $mass = $molar ? BigDecimal::of($molarMass ?? '0') : null;
        } catch (MathException) {
            throw new UnitRefused('unit_value_invalid', 'This is not a number.');
        }
        if ($molar && ! $mass->isPositive()) {
            throw new UnitRefused('unit_molar_mass_missing', 'µmol/L needs the molar mass of exactly this metal or form, and that is not set.');
        }

        return self::text(match (true) {
            $a === $b => $number,
            // mg/L divided by g/mol is mmol/L.
            $b === Unit::MicromolePerLitre => self::divide($number->multipliedBy(self::FACTORS[$a->value])->multipliedBy(1000), $mass),
            $a === Unit::MicromolePerLitre => self::divide($number->multipliedBy($mass), BigDecimal::of(self::FACTORS[$b->value])->multipliedBy(1000)),
            default => self::divide($number->multipliedBy(self::FACTORS[$a->value]), BigDecimal::of(self::FACTORS[$b->value])),
        });
    }

    /** NULL instead of a refusal, for lists where such a value is left out or counted. */
    public static function tryConvert(string $value, string $from, string $to, ?string $fromBasis = null, ?string $toBasis = null, ?string $molarMass = null): ?string
    {
        try {
            return self::convert($value, $from, $to, $fromBasis, $toBasis, $molarMass);
        } catch (UnitRefused) {
            return null;
        }
    }

    /** Plain notation without zeros that say nothing: 0.0500000000 is 0.05, and 1.0E-7 is 0.0000001. */
    public static function text(BigDecimal|string|int|float $value): string
    {
        $text = (string) ($value instanceof BigDecimal ? $value : BigDecimal::of(is_float($value) ? json_encode($value) : $value));

        return str_contains($text, '.') ? rtrim(rtrim($text, '0'), '.') : $text;
    }

    private static function unit(string $unit): Unit
    {
        return Unit::tryFrom($unit) ?? throw new UnitRefused('unit_unknown', in_array(strtolower($unit), ['ppm', 'ppb', 'ppt'], true)
            ? 'ppm and ppb mean something else in water than in soil. Use a unit like mg/L or mg/kg.' : 'This unit is not known.');
    }

    private static function medium(Unit $unit): string
    {
        return $unit->isWater() ? 'water' : 'soil or sediment';
    }

    /** Exact when it can be; otherwise to DIGITS significant digits. */
    private static function divide(BigDecimal $number, BigDecimal $by): BigDecimal
    {
        if ($number->isZero()) {
            return BigDecimal::zero();
        }
        $power = preg_match('/^10*$/', (string) $by->getUnscaledValue()) === 1;
        $size = strlen((string) $number->abs()->getUnscaledValue()) - $number->getScale() - strlen((string) $by->getUnscaledValue()) + $by->getScale();

        return $number->dividedBy($by, $power ? $number->getScale() + strlen((string) $by->getUnscaledValue()) : max(0, self::DIGITS - $size + 1), RoundingMode::HalfUp);
    }
}

<?php

namespace App\Http\Requests\Concerns;

use App\Enums\ConcentrationUnit;
use App\Enums\EnvironmentalMedium;
use Illuminate\Validation\Validator;

/**
 * Cross-field check: the unit must make sense for the medium
 * (mg/L for water, mg/kg for soil, never the other way round).
 */
trait ValidatesUnitForMedium
{
    protected function checkUnitForMedium(Validator $validator, mixed $medium, mixed $unit, string $attribute): void
    {
        $medium = is_string($medium) ? EnvironmentalMedium::tryFrom($medium) : $medium;
        $unit = is_string($unit) ? ConcentrationUnit::tryFrom($unit) : $unit;

        // Invalid values are already reported by their own enum rules.
        if (! $medium instanceof EnvironmentalMedium || ! $unit instanceof ConcentrationUnit) {
            return;
        }

        if (! $medium->allowsUnit($unit)) {
            $allowed = implode(', ', array_map(fn (ConcentrationUnit $u) => $u->value, $medium->units()));

            $validator->errors()->add(
                $attribute,
                "The unit {$unit->value} is not valid for {$medium->label()} standards. Use one of: {$allowed}."
            );
        }
    }
}

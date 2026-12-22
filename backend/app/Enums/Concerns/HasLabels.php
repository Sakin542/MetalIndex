<?php

namespace App\Enums\Concerns;

use Illuminate\Support\Str;

/**
 * Shared helpers for string-backed enums stored as VARCHAR columns.
 * Values are validated in PHP (Rule::enum), not by MySQL ENUM types, so new
 * cases can be added without a schema change.
 */
trait HasLabels
{
    public function label(): string
    {
        return Str::headline($this->value);
    }

    /** @return list<string> */
    public static function values(): array
    {
        return array_column(self::cases(), 'value');
    }
}

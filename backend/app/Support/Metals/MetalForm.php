<?php

namespace App\Support\Metals;

use App\Enums\MetalField;
use App\Enums\MetalType;
use App\Enums\SampleType;
use App\Services\Units\UnitConverter;

/** What the form of a metal offers, the same for a standard metal and for one of an organization. */
class MetalForm
{
    /** @return array<string, mixed> */
    public static function options(): array
    {
        return [
            'types' => array_map(fn (MetalType $t) => ['value' => $t->value, 'label' => $t->label()], MetalType::cases()),
            'sample_types' => array_map(fn (SampleType $t) => ['value' => $t->value, 'label' => $t->label(), 'water' => $t->isWater(), 'units' => array_column($t->medium()->units(), 'value')], SampleType::OFFERED),
            'bases' => UnitConverter::BASES, 'fields' => array_map(fn (MetalField $f) => ['value' => $f->value, 'label' => $f->label(), 'unit' => $f->unit()], MetalField::cases()),
            'roles' => MetalField::ROLES, 'iarc_groups' => array_map(fn ($group, string $words) => ['value' => (string) $group, 'label' => $words], array_keys(MetalField::IARC_GROUPS), MetalField::IARC_GROUPS),
        ];
    }
}

<?php

namespace App\Enums;

use App\Enums\Concerns\HasLabels;

/** Quality control samples check the work. Only a normal one says something about the environment. */
enum QcKind: string
{
    use HasLabels;

    case Normal = 'normal';
    case FieldDuplicate = 'field_duplicate';
    case FieldBlank = 'field_blank';
    case TripBlank = 'trip_blank';
    case EquipmentBlank = 'equipment_blank';

    public function label(): string
    {
        return ucfirst(str_replace('_', ' ', $this->value));
    }

    public function isBlank(): bool
    {
        return in_array($this, [self::FieldBlank, self::TripBlank, self::EquipmentBlank], true);
    }
}

<?php

namespace App\Enums;

use App\Enums\Concerns\HasLabels;

/** Every allowed change of a laboratory is in next(). LaboratoryStatus is something else: where a sample is. */
enum LaboratoryState: string
{
    use HasLabels;

    case Draft = 'draft';
    case Active = 'active';
    case Suspended = 'suspended';
    case Archived = 'archived';

    /** @return list<self> */
    public function next(): array
    {
        return match ($this) {
            self::Draft => [self::Active, self::Archived],
            self::Active => [self::Suspended, self::Archived],
            self::Suspended => [self::Active, self::Archived],
            self::Archived => [self::Draft],
        };
    }
}

<?php

namespace App\Enums;

enum TransferType: string
{
    case Person = 'person';
    case Storage = 'storage';
    case Laboratory = 'laboratory';
    case BetweenLaboratories = 'between_laboratories';
    case Return = 'return';

    public function label(): string
    {
        return match ($this) {
            self::Person => 'Person to person', self::Storage => 'To storage', self::Laboratory => 'To laboratory', self::BetweenLaboratories => 'Between laboratories', self::Return => 'Return',
        };
    }

    /** Ends with a laboratory receipt instead of a simple acceptance, and moves the status of the sample. */
    public function toLaboratory(): bool
    {
        return in_array($this, [self::Laboratory, self::BetweenLaboratories], true);
    }

    public function fromLaboratory(): bool
    {
        return in_array($this, [self::BetweenLaboratories, self::Return], true);
    }
}

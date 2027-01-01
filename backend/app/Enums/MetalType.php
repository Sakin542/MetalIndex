<?php

namespace App\Enums;

use App\Enums\Concerns\HasLabels;

enum MetalType: string
{
    use HasLabels;

    case Metal = 'metal';
    case Metalloid = 'metalloid';

    public function description(): string
    {
        return $this === self::Metal ? 'Metal' : 'Metalloid, managed with heavy metals';
    }
}

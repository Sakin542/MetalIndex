<?php

namespace App\Enums;

use App\Enums\Concerns\HasLabels;

/**
 * Origin of a dataset.
 */
enum DatasetSourceType: string
{
    use HasLabels;

    case Upload = 'upload';
    case Laboratory = 'laboratory';
    case Field = 'field';
    case Import = 'import';
    case Research = 'research';
    case Derived = 'derived';
}

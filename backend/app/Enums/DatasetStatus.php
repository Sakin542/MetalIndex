<?php

namespace App\Enums;

use App\Enums\Concerns\HasLabels;

/**
 * Lifecycle of a dataset.
 */
enum DatasetStatus: string
{
    use HasLabels;

    case Draft = 'draft';
    case Processing = 'processing';
    case Validated = 'validated';
    case Published = 'published';
    case Archived = 'archived';
}

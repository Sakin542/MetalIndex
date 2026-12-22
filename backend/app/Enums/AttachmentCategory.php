<?php

namespace App\Enums;

use App\Enums\Concerns\HasLabels;

/**
 * Kind of attached file.
 */
enum AttachmentCategory: string
{
    use HasLabels;

    case Document = 'document';
    case Image = 'image';
    case Dataset = 'dataset';
    case Report = 'report';
    case Certificate = 'certificate';
    case Other = 'other';
}

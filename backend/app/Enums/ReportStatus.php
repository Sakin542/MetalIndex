<?php

namespace App\Enums;

use App\Enums\Concerns\HasLabels;

/**
 * Lifecycle of a report.
 */
enum ReportStatus: string
{
    use HasLabels;

    case Draft = 'draft';
    case InReview = 'in_review';
    case Approved = 'approved';
    case Published = 'published';
    case Archived = 'archived';
}

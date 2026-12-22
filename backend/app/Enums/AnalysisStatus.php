<?php

namespace App\Enums;

use App\Enums\Concerns\HasLabels;

/**
 * Lifecycle of an analysis run.
 */
enum AnalysisStatus: string
{
    use HasLabels;

    case Draft = 'draft';
    case Queued = 'queued';
    case Running = 'running';
    case Completed = 'completed';
    case Failed = 'failed';
    case Archived = 'archived';
}

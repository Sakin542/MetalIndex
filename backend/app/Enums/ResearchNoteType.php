<?php

namespace App\Enums;

use App\Enums\Concerns\HasLabels;

/**
 * Kind of research note.
 */
enum ResearchNoteType: string
{
    use HasLabels;

    case Observation = 'observation';
    case Hypothesis = 'hypothesis';
    case Methodology = 'methodology';
    case Meeting = 'meeting';
    case Documentation = 'documentation';
    case Other = 'other';
}

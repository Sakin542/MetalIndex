<?php

namespace App\Enums;

use App\Enums\Concerns\HasLabels;

/** What kind of study a project is. */
enum ResearchType: string
{
    use HasLabels;

    case BaselineStudy = 'baseline_study';
    case Monitoring = 'monitoring';
    case ImpactAssessment = 'impact_assessment';
    case AcademicThesis = 'academic_thesis';
    case Other = 'other';
}

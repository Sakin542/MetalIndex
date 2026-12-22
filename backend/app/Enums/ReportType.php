<?php

namespace App\Enums;

use App\Enums\Concerns\HasLabels;

/**
 * Kind of report.
 */
enum ReportType: string
{
    use HasLabels;

    case ResearchReport = 'research_report';
    case PollutionAssessment = 'pollution_assessment';
    case LaboratoryReport = 'laboratory_report';
    case GisReport = 'gis_report';
    case ProjectReport = 'project_report';
    case QaqcReport = 'qaqc_report';
}

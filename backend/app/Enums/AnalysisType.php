<?php

namespace App\Enums;

use App\Enums\Concerns\HasLabels;

/**
 * Kind of analysis.
 */
enum AnalysisType: string
{
    use HasLabels;

    case DescriptiveStatistics = 'descriptive_statistics';
    case Correlation = 'correlation';
    case Pca = 'pca';
    case Clustering = 'clustering';
    case Regression = 'regression';
    case Spatial = 'spatial';
    case PollutionIndex = 'pollution_index';
    case Trend = 'trend';
    case MachineLearning = 'machine_learning';
    case Other = 'other';
}

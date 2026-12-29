<?php

namespace App\Services\Spatial;

use App\Events\SpatialAnalysisChanged;
use App\Models\SpatialAnalysis;
use App\Models\User;
use App\Services\Live\LiveChannels as Channels;

/** Live messages about spatial analyses. */
class LiveChannels extends Channels
{
    /** After every change of the status. */
    public function tell(int $analysisId): void
    {
        $analysis = SpatialAnalysis::query()->with('currentVersion:id,organization_id,spatial_analysis_id,number')->find($analysisId);
        $analysis === null || $this->send(
            $analysis->project_id, 'gis.view',
            fn (User $user) => SpatialAnalysis::query()->visibleTo($user)->whereKey($analysis->id)->exists(),
            fn (array $channels) => new SpatialAnalysisChanged($channels, $analysis->id, $analysis->currentVersion?->number, $analysis->status, $analysis->is_outdated),
        );
    }
}

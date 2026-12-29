<?php

namespace App\Services\Samples;

use App\Enums\SampleType;
use App\Models\Project;
use App\Models\Sample;
use App\Models\SampleCounter;
use App\Services\Organizations\OrganizationSettingsService;
use App\Support\Tenancy\TenantContext;

/**
 * Sample IDs like MI-2026-001-SW-0001, in the format of the organization. The number comes
 * from a counter that only goes up, so the ID of a deleted or cancelled sample is never
 * given again.
 */
class SampleIds
{
    public const DEFAULT = '{project}-{type}-{number}';

    public const TOKENS = ['{project}', '{type}', '{year}', '{number}'];

    public function __construct(private readonly OrganizationSettingsService $settings) {}

    /** Call it in a transaction: the counter stays locked until the sample is saved. */
    public function next(Project $project, SampleType $type): string
    {
        $format = $this->settings->all(TenantContext::current()->organization())['sample_id_format'];
        $scope = strtr($format, ['{project}' => $project->project_code, '{type}' => $type->code(), '{year}' => now()->format('Y')]);

        $counter = SampleCounter::query()->createOrFirst(['scope' => $scope]);
        $number = (int) SampleCounter::query()->whereKey($counter->id)->lockForUpdate()->value('last_number');

        // An ID that was typed before this step, or that another format gives too, is skipped.
        do {
            $code = str_replace('{number}', str_pad((string) ++$number, 4, '0', STR_PAD_LEFT), $scope);
        } while (Sample::query()->withTrashed()->where('sample_code', $code)->exists());

        SampleCounter::query()->whereKey($counter->id)->update(['last_number' => $number]);

        return $code;
    }
}

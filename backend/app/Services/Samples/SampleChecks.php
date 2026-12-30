<?php

namespace App\Services\Samples;

use App\Enums\DepthReference;
use App\Enums\FieldReading;
use App\Enums\QcKind;
use App\Enums\SampleType;
use App\Enums\SiteStatus;
use App\Models\Project;
use App\Models\Sample;
use App\Models\SampleContainer;
use App\Models\SamplingSite;
use App\Models\SiteDepth;
use App\Services\Organizations\OrganizationSettingsService;
use App\Services\Projects\ProjectTransaction;
use App\Services\Sites\SiteService;
use App\Support\Sites\Coordinate;
use App\Support\Sites\SiteRules;
use App\Support\Tenancy\TenantContext;
use Illuminate\Support\Carbon;

/**
 * Whether the fields of a sample fit together. Errors stop the save; warnings only ask the
 * person to look again. Nothing is changed for them.
 */
class SampleChecks
{
    /** Clocks of phones and servers are never exactly the same. */
    public const CLOCK_MINUTES = 5;

    /** @var array<string, mixed>|null What was looked up, while many samples are checked at one moment */
    private ?array $known = null;

    public function __construct(private readonly OrganizationSettingsService $settings, private readonly HoldingTimes $holding) {}

    /** For the preview of a file: nothing is saved in between, so the same question is asked once. */
    public function many(callable $work): mixed
    {
        $this->known = [];
        try {
            return $work();
        } finally {
            $this->known = null;
        }
    }

    private function ask(string $question, callable $answer): mixed
    {
        return $this->known === null ? $answer() : $this->known[$question] ??= $answer();
    }

    private function setting(string $key): mixed
    {
        return $this->ask('settings', fn () => $this->settings->all(TenantContext::current()->organization()))[$key];
    }

    /** What follows from other fields: the moment in UTC, metres, the distance to the site, and nothing that does not belong to the type. */
    public function complete(Sample $sample): void
    {
        $day = $sample->collection_date?->toDateString();
        $time = $sample->collection_time;
        if ($day !== null && $sample->isDirty(['collection_date', 'collection_time'])) {
            $sample->collected_timezone ??= $this->settings->preferences(TenantContext::current()->organization())['timezone'];
        }
        // An older sample can have a time without a zone. That zone is not guessed.
        $sample->collected_at = $day !== null && $time !== null && $sample->collected_timezone !== null ? Carbon::parse("{$day} {$time}", $sample->collected_timezone)->utc() : null;
        $time === null || $sample->time_unknown_reason = null;

        $unit = $sample->depth_unit;
        foreach (['sample_depth' => 'depth_top_m', 'depth_bottom' => 'depth_bottom_m'] as $typed => $metres) {
            $sample->{$metres} = $sample->{$typed} === null ? null : SiteRules::metres($sample->{$typed}, $unit ?? 'm');
        }
        $sample->sample_depth === null && $sample->depth_bottom === null
            ? $sample->depth_unit = $sample->depth_reference = null
            : $sample->depth_reference ??= $sample->sample_type->depthReferences()[0];

        $sample->sample_type->isWater() || $sample->is_filtered = null;
        $sample->is_filtered || $sample->filtered_where = $sample->filter_pore_um = null;
        $sample->collection_kind === 'composite' || $sample->composite_count = $sample->composite_parts = null;
        $sample->qc_kind === QcKind::FieldDuplicate || $sample->original_sample_id = null;

        // Somebody typed another place over that of the phone: it is not from its GPS any more.
        if ($sample->exists && $sample->isDirty(['latitude', 'longitude']) && $sample->gps_source !== null && ! $sample->isDirty(['gps_source', 'gps_captured_at'])) {
            $sample->fill(['gps_source' => 'manual', 'gps_altitude' => null, 'gps_captured_at' => null]);
        }
        $sample->latitude === null && $sample->fill(['gps_source' => null, 'gps_altitude' => null, 'gps_captured_at' => null]);

        $place = $sample->latitude === null || $sample->longitude === null ? null : $sample->samplingSite()->withTrashed()->first(['id', 'organization_id', 'latitude', 'longitude']);
        $sample->site_distance_m = $place === null ? null : (int) round(Coordinate::metres($sample->latitude, $sample->longitude, $place->latitude, $place->longitude));
        $place === null && $sample->gps_accuracy = null;
    }

    /** @return array<string, list<string>> field of the form => messages */
    public function errors(Sample $sample, Project $project): array
    {
        $errors = [];
        $type = $sample->sample_type;
        $details = $sample->type_details ?? [];

        if (! in_array($type, SampleType::OFFERED, true) && $sample->isDirty('sample_type')) {
            $errors['sample_type'] = 'Choose Groundwater, Surface Water, Soil or Sediment.';
        }
        if ($sample->isDirty('sampling_site_id')) {
            $site = $this->ask("site {$sample->sampling_site_id}", fn () => SamplingSite::query()->where('project_id', $project->id)->find($sample->sampling_site_id));
            $errors['sampling_site_id'] = match (true) {
                $site === null => 'This site is not in the project.', $site->site_status === SiteStatus::Archived => 'This site is archived. Restore it before you take samples there.',
                $site->site_status === SiteStatus::Proposed && $sample->sampling_visit_id === null => 'This site waits for the approval of a Project Manager.', default => null,
            };
        }
        if ($sample->isDirty('sampling_visit_id') && $sample->sampling_visit_id !== null && $sample->visit()->first()?->projectId() !== $project->id) {
            $errors['sampling_visit_id'] = 'This visit is not in the project.';
        }
        // A manager accepts the record of somebody who left the project: the collector stays who it was.
        $people = ProjectTransaction::isOnBehalf() ? [] : array_filter(['collected_by' => $sample->isDirty('collected_by') ? [$sample->collected_by] : [], 'team' => $sample->isDirty('team_member_ids') ? $sample->team_member_ids ?? [] : []]);
        foreach ($people as $field => $ids) {
            $ids = array_filter($ids);
            $ids === [] || $this->ask('members '.implode(',', $ids), fn () => $project->members()->whereKey($ids)->count()) === count($ids) || $errors[$field] = 'Choose members of this project.';
        }

        if ($sample->isDirty(['latitude', 'longitude']) && $sample->latitude !== null && (float) $sample->latitude === 0.0 && (float) $sample->longitude === 0.0) {
            $errors['latitude'] = '0, 0 is not the place of a sample. Capture the position again, or type it.';
        }
        if (($details['purged'] ?? false) && ! isset($details['purge_minutes']) && ! isset($details['purge_volume_l'])) {
            $errors['details.purge_minutes'] = 'Enter the purging time or the purged volume.';
        }
        if ($sample->collection_kind === 'composite' && $sample->composite_count === null && count($sample->composite_parts ?? []) < 2) {
            $errors['composite_count'] = 'Say how many sub-samples it has, or list them.';
        }
        if ($sample->qc_kind === QcKind::FieldDuplicate) {
            $original = $sample->original_sample_id === null ? null : Sample::query()->where('project_id', $project->id)->find($sample->original_sample_id);
            $errors['original_sample_id'] = match (true) {
                $original === null => 'Choose the sample this is a duplicate of.', $original->is($sample) => 'A sample cannot be a duplicate of itself.',
                $original->qc_kind !== QcKind::Normal => 'The original must be a normal sample.', $original->sample_type !== $type => 'A duplicate has the same type as its original.', default => null,
            };
        }

        return array_map(fn (string $message) => [$message], array_filter([...$errors, ...$this->time($sample), ...$this->depth($sample)]));
    }

    /** What a collected sample cannot be without. @return array<string, list<string>> */
    public function missing(Sample $sample, bool $hasContainer): array
    {
        return array_map(fn (string $message) => [$message], array_filter([
            'sampling_site_id' => $sample->sampling_site_id === null ? 'Choose the sampling site.' : null,
            'collection_date' => $sample->collection_date === null ? 'Enter the sampling date.' : null,
            'collection_time' => $sample->collection_date !== null && $sample->collection_time === null && ($sample->time_unknown_reason ?? '') === '' ? 'Enter the sampling time, or say why it is unknown.' : null,
            'collected_by' => $sample->collected_by === null ? 'Choose who took the sample.' : null,
            'depth_top' => $sample->sample_depth === null && ! $sample->qc_kind->isBlank() && $this->needsDepth($sample->sample_type) ? 'Enter the depth.' : null,
            'containers' => $hasContainer ? null : 'Add at least one container.',
        ]));
    }

    /** From a well the water often comes out of a pipe, so its depth can stay open. */
    public static function needsDepth(SampleType $type): bool
    {
        return in_array($type, [SampleType::SurfaceWater, SampleType::Soil, SampleType::Sediment], true);
    }

    /** @return array<string, ?string> */
    private function time(Sample $sample): array
    {
        if ($sample->collection_date === null) {
            return ['collection_date' => $sample->collection_time === null ? null : 'Enter the sampling date too.'];
        }
        $zone = $sample->collected_timezone ?? config('app.timezone');
        $day = $sample->collection_date->toDateString();
        if ($sample->collected_at === null) {
            return ['collection_date' => $day > now($zone)->toDateString() ? 'The sampling date is in the future.' : null];
        }

        return ['collection_time' => match (true) {
            $sample->collected_at->gt(now()->addMinutes(self::CLOCK_MINUTES)) => 'The sampling time is in the future.',
            // When clocks go forward, an hour is missing.
            $sample->collected_at->copy()->setTimezone($zone)->format('Y-m-d H:i') !== $day.' '.substr($sample->collection_time, 0, 5) => 'On this day the clock did not show this time in the time zone.',
            default => null,
        }];
    }

    /** @return array<string, ?string> */
    private function depth(Sample $sample): array
    {
        [$top, $bottom] = [$sample->sample_depth, $sample->depth_bottom];
        if ($top === null && $bottom === null) {
            return [];
        }

        return [
            'depth_top' => match (true) {
                $top === null => 'Enter the top depth too.', (float) $sample->depth_top_m > 12000 => 'A depth can be 12,000 m at most.', default => null,
            },
            'depth_unit' => $sample->depth_unit === null ? 'Choose cm or m.' : null,
            'depth_bottom' => $top !== null && $bottom !== null && (float) $bottom < (float) $top ? 'The bottom cannot be above the top.' : null,
            'depth_reference' => in_array($sample->depth_reference, $sample->sample_type->depthReferences(), true) ? null : 'A depth of this sample type is not measured from there.',
        ];
    }

    /** @param  list<array<string, mixed>>  $readings  @return array<string, list<string>> */
    public function readingErrors(SampleType $type, array $readings): array
    {
        if ($readings !== [] && ! $type->isWater()) {
            return ['readings' => ['Field readings are only for water samples.']];
        }
        $errors = [];
        foreach ($readings as $i => $reading) {
            $parameter = FieldReading::from($reading['parameter']);
            $limits = $parameter->units()[$reading['unit']] ?? null;
            if ($limits === null) {
                $errors["readings.{$i}.unit"] = ['Choose '.implode(' or ', array_keys($parameter->units())).'.'];
            } elseif ($reading['value'] < $limits['possible'][0] || $reading['value'] > $limits['possible'][1]) {
                $errors["readings.{$i}.value"] = ["{$parameter->label()} is between {$limits['possible'][0]} and ".FieldReading::text($limits['possible'][1], $reading['unit']).'.'];
            }
        }

        return $errors;
    }

    /**
     * @param  list<array<string, mixed>>  $readings
     * @param  iterable<SampleContainer>  $containers
     * @return list<array{rule: string, field: string, message: string}>
     */
    public function warnings(Sample $sample, Project $project, array $readings, iterable $containers): array
    {
        $warnings = [];
        $warn = function (string $rule, string $field, string $message) use (&$warnings) {
            $warnings[] = ['rule' => $rule, 'field' => $field, 'message' => $message];
        };

        if (($sample->field_code ?? '') !== '') {
            $used = Sample::query()->where('project_id', $project->id);
            $other = $this->known === null
                ? $used->when($sample->exists, fn ($q) => $q->whereKeyNot($sample->getKey()))->whereRaw('lower(field_code) = ?', [mb_strtolower($sample->field_code)])->value('sample_code')
                : $this->ask('field codes', fn () => $used->whereNotNull('field_code')->toBase()->get(['id', 'sample_code', 'field_code'])->groupBy(fn ($row) => mb_strtolower($row->field_code)))
                    ->get(mb_strtolower($sample->field_code))?->firstWhere('id', '!=', $sample->getKey())?->sample_code;
            $other === null || $warn('duplicate_field_code', 'field_code', "The field ID {$sample->field_code} is already used by {$other}.");
        }
        $day = $sample->collection_date?->toDateString();
        if ($day !== null && $sample->sampling_visit_id !== null && ($visit = $sample->relationLoaded('visit') ? $sample->visit : $sample->visit()->first()) !== null && ($day < $visit->start_date->toDateString() || $day > $visit->end_date->toDateString())) {
            $warn('outside_visit', 'collection_date', "The day of the sample is outside the visit ({$visit->start_date->toDateString()} to {$visit->end_date->toDateString()}).");
        }
        if ($day !== null && (($project->start_date !== null && $day < $project->start_date->toDateString()) || ($project->end_date !== null && $day > $project->end_date->toDateString()))) {
            $warn('outside_project', 'collection_date', 'This day is outside the time of the project.');
        }
        if ($sample->site_distance_m !== null && $sample->site_distance_m > (int) $this->setting('sample_gps_warning_m')) {
            $warn('far_from_site', 'latitude', "This place is {$sample->site_distance_m} m from the site. The site is not moved.");
        }
        $needed = $sample->gps_accuracy === null ? null : $this->setting('field_gps_accuracy_m');
        if ($needed !== null && (float) $sample->gps_accuracy > $needed) {
            $warn('poor_accuracy', 'gps_accuracy', 'The accuracy is '.round((float) $sample->gps_accuracy)." m. Your organization asks for {$needed} m or better.");
        }
        if ($sample->sample_depth !== null && $sample->sampling_site_id !== null) {
            $planned = $this->ask("depths {$sample->sampling_site_id}", fn () => SiteDepth::query()->where('sampling_site_id', $sample->sampling_site_id)->get());
            $planned->isEmpty() || $planned->contains(fn (SiteDepth $depth) => $this->fits($sample, $depth)) || $warn('other_depth', 'depth_top', 'The site plans another depth: '.SiteService::depthText($planned).'.');
        }
        if (! $sample->isPlanned() && $sample->sample_type->isWater() && $sample->is_filtered === null) {
            $warn('filter_unknown', 'is_filtered', 'Say whether the water was filtered. Without it nobody knows if a result is dissolved or total metal.');
        }
        foreach ($readings as $i => $reading) {
            $parameter = FieldReading::from($reading['parameter']);
            [$low, $high] = $this->setting('field_reading_limits')[$parameter->value][$reading['unit']] ?? $parameter->units()[$reading['unit']]['likely'] ?? [-INF, INF]; // a wrong unit is an error already
            $reading['value'] < $low || $reading['value'] > $high ? $warn("unusual_{$parameter->value}", "readings.{$i}.value", "{$parameter->label()} ".FieldReading::text($reading['value'], $reading['unit']).' is unusual. Check it again.') : null;
        }
        foreach ($containers as $i => $container) {
            ($problem = $this->holding->mismatch($sample, $container)) === null || $warn('wrong_container_'.($i + 1), "containers.{$i}.exception_reason", $problem);
        }

        return $warnings;
    }

    private function fits(Sample $sample, SiteDepth $planned): bool
    {
        [$min, $max, $top, $bottom] = [(float) $planned->min_depth_m, (float) $planned->max_depth_m, (float) $sample->depth_top_m, $sample->depth_bottom_m];
        $reference = $sample->depth_reference ?? DepthReference::Ground;

        return $planned->measured_from === $reference && ($bottom === null
            ? $top >= $min - 0.0005 && $top <= $max + 0.0005
            : abs($top - $min) < 0.0005 && abs((float) $bottom - $max) < 0.0005);
    }
}

<?php

namespace App\Services\Field;

use App\Enums\FieldPhotoCategory;
use App\Enums\FieldSiteStatus;
use App\Enums\QcKind;
use App\Enums\SampleStatus;
use App\Enums\SiteStatus;
use App\Models\FieldSession;
use App\Models\FieldValidationResult;
use App\Models\Project;
use App\Models\Sample;
use App\Models\SampleContainer;
use App\Models\SampleReading;
use App\Models\SamplingPlanPoint;
use App\Models\SamplingSite;
use App\Models\SamplingVisit;
use App\Services\Organizations\OrganizationSettingsService;
use App\Services\Samples\HoldingTimes;
use App\Services\Samples\SampleChecks;
use App\Services\Samples\SampleService;
use App\Support\Field\FieldText;
use App\Support\Tenancy\TenantContext;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * What is wrong with the field work of a visit. An error keeps it from being finished, a
 * warning needs a reason, an info is only told. What a sample must have is decided by
 * SampleChecks; lib/field/rules.js of the frontend says the same without a connection, and
 * both are tested with tests/Fixtures/field-rules.json.
 */
class FieldChecks
{
    /** Seconds a phone may be wrong. */
    public const CLOCK_S = 300;

    /** Not worth a reason. */
    private const INFO = ['filter_unknown'];

    private const OF_SITE = [FieldPhotoCategory::SiteOverview, FieldPhotoCategory::SamplingPoint];

    private const OF_SAMPLE = [FieldPhotoCategory::Sample, FieldPhotoCategory::Label];

    public function __construct(private readonly SampleChecks $samples, private readonly OrganizationSettingsService $settings) {}

    /**
     * One sample, as it is written down now.
     *
     * @param  list<array<string, mixed>>  $readings
     * @param  iterable<SampleContainer>  $containers
     * @return list<array{rule: string, level: string, field: ?string, message: string, reason: ?string}>
     */
    public function ofSample(Sample $sample, Project $project, array $readings, iterable $containers, HoldingTimes $holding): array
    {
        $rows = [];
        $containers = collect($containers);
        $reasons = $sample->field_reasons ?? [];
        $add = function (string $rule, string $level, ?string $field, string $message, ?string $reason = null) use (&$rows, $reasons) {
            $rows[] = ['rule' => $rule, 'level' => $level, 'field' => $field, 'message' => $message, 'reason' => $reason ?? $reasons[$rule] ?? null];
        };
        // The form of a phone has one place for each kind of reading.
        $field = fn (string $key) => preg_replace_callback('/^readings\.(\d+)\..*/', fn (array $m) => "readings.{$readings[(int) $m[1]]['parameter']}", $key);

        $errors = [...($sample->isPlanned() ? [] : $this->samples->missing($sample, $containers->isNotEmpty())), ...$this->samples->errors($sample, $project), ...$this->samples->readingErrors($sample->sample_type, $readings)];
        foreach ($errors as $key => [$message]) {
            $add('invalid', 'error', $field($key), $message);
        }
        if ($sample->isPlanned()) {
            return $rows;
        }
        foreach ($this->samples->warnings($sample, $project, $readings, $containers) as $w) {
            $its = str_starts_with($w['rule'], 'wrong_container_') ? $containers[(int) substr($w['rule'], 16) - 1]->exception_reason : null;
            $add($w['rule'], in_array($w['rule'], self::INFO, true) ? 'info' : 'warning', $field($w['field']), $w['message'], $its);
        }
        if ($sample->latitude === null) {
            $sample->qc_kind->isBlank() || $add('no_position', 'warning', 'latitude', 'No position was captured.');
        } elseif (in_array($sample->gps_source, ['manual', 'map'], true)) {
            $add('position_not_gps', 'warning', 'latitude', $sample->gps_source === 'manual' ? 'The position was typed by hand, not measured by GPS.' : 'The position was set on the map, not measured by GPS.');
        }
        $names = $holding->notSetFor($sample);
        if ($names !== [] || (! $sample->qc_kind->isBlank() && $holding->rules($sample->sample_type, $project->id)->whereNotNull('holding_hours')->isEmpty())) {
            $add('holding_not_set', 'info', null, 'Holding time not set'.($names === [] ? '' : ' for '.implode(', ', $names)).'.');
        }

        return $rows;
    }

    /** A sample while it is written, before it is saved. @param  array<string, mixed>  $values  Checked with SampleRules  @return list<array<string, mixed>> */
    public function ofDraft(Project $project, ?Sample $sample, array $values): array
    {
        $draft = app(SampleService::class)->draft($project, $sample, $values);
        $containers = array_key_exists('containers', $values) || $sample === null ? array_map(fn (array $c) => new SampleContainer($c), $values['containers'] ?? []) : $sample->containers()->get();

        return $this->ofSample($draft, $project, $values['readings'] ?? [], $containers, app(HoldingTimes::class));
    }

    /**
     * The whole visit.
     *
     * @return list<array{rule: string, level: string, field: ?string, message: string, reason: ?string, sample_id: ?int, sampling_site_id: ?int}>
     */
    public function of(SamplingVisit $visit): array
    {
        $visit->loadMissing('plan.project');
        $project = $visit->plan->project;
        $settings = $this->settings->all(TenantContext::current()->organization());
        $given = $visit->field_reasons ?? [];
        $rows = [];
        $add = function (string $rule, string $level, string $message, ?Sample $sample = null, ?SamplingSite $site = null, ?string $field = null, ?string $reason = null) use (&$rows, $given) {
            $ref = FieldText::ref($sample ?? $site) ?? 'visit';
            $rows[] = ['rule' => $rule, 'level' => $level, 'field' => $field, 'message' => $message, 'reason' => $reason ?? $given["{$rule}@{$ref}"] ?? null, 'sample_id' => $sample?->id, 'sampling_site_id' => $site?->id];
        };

        $samples = Sample::query()->where('sampling_visit_id', $visit->id)->whereNot('status', SampleStatus::Cancelled)->with(['containers', 'readings'])->orderBy('id')->get();
        $samples->each->setRelation('visit', $visit);
        $sites = self::sites($visit);
        $progress = $visit->siteProgress()->get()->keyBy('sampling_site_id');
        $photos = $visit->fieldPhotos()->get(['id', 'organization_id', 'sampling_visit_id', 'field_category', 'attachable_type', 'attachable_id']);
        $has = fn (FieldPhotoCategory $c, ?string $type = null, ?int $id = null) => $photos->contains(fn ($p) => $p->field_category === $c && ($type === null || ($p->attachable_type === $type && $p->attachable_id === $id)));
        $needed = collect($visit->plan->field_requirements['photos'] ?? [])->map(FieldPhotoCategory::from(...));
        $holding = app(HoldingTimes::class);

        foreach ($sites as $site) {
            $its = $progress[$site->id] ?? null;
            $name = "{$site->site_code} {$site->site_name}";
            if (! in_array($its?->status, [FieldSiteStatus::Done, FieldSiteStatus::Skipped], true)) {
                $add('site_open', 'error', "{$name}: mark the site as done, or skip it with a reason.", site: $site);
            }
            $site->site_status !== SiteStatus::Proposed || $add('site_proposed', 'info', "{$name} waits for the approval of a Project Manager.", site: $site);
            if ($its?->status === FieldSiteStatus::Done) {
                $samples->contains('sampling_site_id', $site->id) || $add('site_without_sample', 'warning', "{$name} has no sample.", site: $site);
                foreach ($needed->filter(fn (FieldPhotoCategory $c) => in_array($c, self::OF_SITE, true)) as $category) {
                    $has($category, 'sampling_site', $site->id) || $add("photo_missing_{$category->value}", 'warning', "{$name}: the plan asks for a photo of this kind: ".strtolower($category->label()).'.', site: $site, field: 'photos');
                }
            }
        }

        $this->samples->many(function () use ($samples, $project, $holding, $progress, $needed, $has, $add) {
            foreach ($samples as $sample) {
                foreach ($this->ofSample($sample, $project, $sample->readings->map(fn (SampleReading $r) => ['parameter' => $r->parameter->value, 'value' => (float) $r->value, 'unit' => $r->unit])->all(), $sample->containers, $holding) as $row) {
                    $add($row['rule'], $row['level'], $row['message'], $sample, field: $row['field'], reason: $row['reason']);
                }
                if ($sample->isPlanned()) {
                    ($progress[$sample->sampling_site_id] ?? null)?->status === FieldSiteStatus::Skipped || $add('sample_not_collected', 'warning', 'This planned sample was not collected.', $sample, reason: $sample->field_reasons['sample_not_collected'] ?? null);

                    continue;
                }
                foreach ($needed->filter(fn (FieldPhotoCategory $c) => in_array($c, self::OF_SAMPLE, true)) as $category) {
                    $has($category, 'sample', $sample->id) || $add("photo_missing_{$category->value}", 'warning', 'The plan asks for a photo of this kind: '.strtolower($category->label()).'.', $sample, field: 'photos', reason: $sample->field_reasons["photo_missing_{$category->value}"] ?? null);
                }
            }
        });

        foreach ($needed->reject(fn (FieldPhotoCategory $c) => in_array($c, [...self::OF_SITE, ...self::OF_SAMPLE], true)) as $category) {
            $has($category) || $add("photo_missing_{$category->value}", 'warning', 'The plan asks for a photo of this kind: '.strtolower($category->label()).'.', field: 'photos');
        }
        foreach ($visit->plan->field_requirements['qc'] ?? [] as $kind => $count) {
            $found = $samples->filter(fn (Sample $s) => $s->qc_kind->value === $kind && ! $s->isPlanned())->count();
            $found >= $count || $add("qc_missing_{$kind}", 'warning', QcKind::from($kind)->label().": {$found} of {$count} collected.");
        }
        foreach ($visit->fieldSessions()->with(['device', 'user:id,name'])->get() as $session) {
            $this->ofPhone($session, $add);
        }
        if ($visit->finished_at !== null) {
            $signed = $visit->signatures()->where('status', 'valid')->pluck('role');
            $signed->contains('collector') || $add('signature_missing', 'info', 'The field record is not signed yet.');
            $settings['field_second_signature'] !== 'required' || $signed->intersect(['leader', 'witness'])->isNotEmpty() || $add('second_signature_missing', 'info', 'The second signature is missing.');
        }

        return $rows;
    }

    private function ofPhone(FieldSession $session, \Closure $add): void
    {
        $offset = $session->device->clock_offset_s;
        if (abs($offset) > self::CLOCK_S) {
            $add("clock_wrong_{$session->field_device_id}", 'warning', "The clock of the phone of {$session->user->name} is ".round(abs($offset) / 60).' minutes '.($offset > 0 ? 'slow' : 'fast').'. Compare the times of the samples.');
        }
        $session->waiting === 0 || $add("waiting_{$session->field_device_id}", 'warning', "{$session->waiting} ".($session->waiting === 1 ? 'record' : 'records')." on the phone of {$session->user->name} were not sent yet at its last contact.");
    }

    /** Where the visit goes: the sites of its points, those proposed on the way, and every other one with work. @return Collection<int, SamplingSite> */
    public static function sites(SamplingVisit $visit): Collection
    {
        $planned = self::points($visit)->pluck('sampling_site_id')->unique();
        $others = [...$visit->siteProgress()->pluck('sampling_site_id'), ...Sample::query()->where('sampling_visit_id', $visit->id)->whereNot('status', SampleStatus::Cancelled)->distinct()->pluck('sampling_site_id')];
        $order = $planned->flip();

        return SamplingSite::query()->withTrashed()->with('depths')->where(fn ($q) => $q->whereKey([...$planned, ...$others])->orWhere('proposed_in_visit_id', $visit->id))
            ->whereNot('site_status', SiteStatus::Archived)->orderBy('id')->get()->sortBy(fn (SamplingSite $s) => $order[$s->id] ?? count($order) + $s->id)->values();
    }

    /** The points of the plan that this visit goes to and that have a site. @return Collection<int, SamplingPlanPoint> */
    public static function points(SamplingVisit $visit): Collection
    {
        return SamplingPlanPoint::query()->used()->where('sampling_plan_id', $visit->sampling_plan_id)->whereNotNull('sampling_site_id')->when($visit->point_ids !== null, fn ($q) => $q->whereKey($visit->point_ids))->orderBy('id')->get();
    }

    /** Works it out again and keeps it, for lists and the field monitor. */
    public function save(SamplingVisit $visit): void
    {
        DB::transaction(function () use ($visit) {
            $visit = SamplingVisit::query()->lockForUpdate()->find($visit->id);
            if ($visit === null) {
                return;
            }
            $rows = $visit->started_at === null && $visit->siteProgress()->doesntExist() && $visit->samples()->whereNot('status', SampleStatus::Planned)->doesntExist() ? [] : $this->of($visit);
            $line = fn (array $r) => json_encode([$r['rule'], $r['level'], $r['field'], $r['message'], $r['reason'], $r['sample_id'], $r['sampling_site_id']]);
            $before = $visit->problems()->get();
            if ($before->map(fn (FieldValidationResult $r) => $line($r->getAttributes()))->all() === array_map($line, $rows)) {
                return;
            }
            $visit->problems()->toBase()->delete();
            $same = ['organization_id' => $visit->organization_id, 'project_id' => $visit->projectId(), 'sampling_visit_id' => $visit->id, 'created_at' => now(), 'updated_at' => now()];
            foreach (array_chunk($rows, 200) as $some) {
                FieldValidationResult::query()->toBase()->insert(array_map(fn (array $r) => [...$r, 'message' => mb_substr($r['message'], 0, 500), ...$same], $some));
            }
        });
    }

    /** What keeps a visit from being finished: every error, and every warning without a reason. @param  list<array<string, mixed>>  $rows  @return list<array<string, mixed>> */
    public static function blocking(array $rows): array
    {
        return array_values(array_filter($rows, fn (array $r) => $r['level'] === 'error' || ($r['level'] === 'warning' && trim((string) $r['reason']) === '')));
    }
}

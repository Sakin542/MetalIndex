<?php

namespace App\Services\Field;

use App\Enums\FieldPhotoCategory;
use App\Enums\FieldSiteStatus;
use App\Enums\SampleStatus;
use App\Enums\SiteStatus;
use App\Enums\SiteType;
use App\Http\Resources\Samples\SampleDetailResource;
use App\Http\Resources\Sampling\VisitResource;
use App\Models\Attachment;
use App\Models\FieldNote;
use App\Models\FieldSignature;
use App\Models\FieldValidationResult;
use App\Models\Sample;
use App\Models\SampleContainer;
use App\Models\SampleReading;
use App\Models\SamplingPlanPoint;
use App\Models\SamplingSite;
use App\Models\SamplingVisit;
use App\Models\SiteDepth;
use App\Models\TrackingCode;
use App\Models\User;
use App\Policies\RecordPolicy;
use App\Services\Organizations\OrganizationSettingsService;
use App\Services\Samples\HoldingTimes;
use App\Services\Samples\SampleOptions;
use App\Services\Sites\SiteService;
use App\Support\Field\FieldText;
use App\Support\Projects\ProjectAccess;
use App\Support\Tenancy\TenantContext;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;

/**
 * The field record of a visit as the API gives it: for the page of the visit, and with all a
 * phone needs to go on without a connection. The number of queries does not depend on how
 * much was collected.
 */
class FieldRows
{
    /** Pre-printed labels and field IDs that a phone can check without a connection. */
    private const MOST = 5000;

    public function __construct(private readonly OrganizationSettingsService $settings, private readonly HoldingTimes $holding, private readonly SampleOptions $options, private readonly RecordPolicy $policy) {}

    /** What this person may see of the visit. @return array<string, mixed> */
    public function record(Request $request, SamplingVisit $visit): array
    {
        $user = $request->user();
        $access = ProjectAccess::ofRequest($request);
        $visit->loadMissing(['plan.project', 'team'])->loadMissing(VisitResource::WITH); // the whole plan first
        $project = $visit->projectId();
        $internal = $access->seesInternal($project);
        $samples = $this->samples($visit, $user);
        $limited = $this->isLimited($access, $project);
        $ids = array_column($samples, 'id');
        $sites = $this->sites($visit, $internal);

        return [
            'visit' => $this->visit($request, $visit),
            'sites' => $limited ? array_values(array_filter($sites, fn (array $s) => in_array($s['id'], array_column(array_column($samples, 'sampling_site'), 'id'), true))) : $sites,
            'points' => $this->points($visit), 'samples' => $internal ? $samples : array_map(fn (array $s) => array_diff_key($s, ['notes' => 0, 'field_reasons' => 0]), $samples),
            'notes' => $internal ? $this->notes($visit)->when($limited, fn (Collection $c) => $c->whereIn('sample_id', $ids))->values()->all() : [],
            'photos' => $this->photos($visit)->when($limited, fn (Collection $c) => $c->whereIn('sample_id', $ids))->values()->all(),
            'signatures' => $this->signatures($visit),
            'problems' => $internal ? $this->problems($visit)->when($limited, fn (Collection $c) => $c->whereIn('sample_id', $ids))->values()->all() : [],
        ];
    }

    /** The same, and the lists, rules and codes for work without a connection. @return array<string, mixed> */
    public function package(Request $request, SamplingVisit $visit): array
    {
        $record = $this->record($request, $visit);
        $project = $visit->plan->project;
        $settings = $this->settings->all(TenantContext::current()->organization());
        $own = array_column($record['samples'], 'id');

        return [
            ...$record,
            'options' => array_diff_key($this->options->ofProject($request->user(), $project), ['visits' => 0]),
            'project' => [...$project->only(['id', 'name', 'project_code']), 'start_date' => $project->start_date?->toDateString(), 'end_date' => $project->end_date?->toDateString(), 'study_area' => $project->studyArea()->first(['id', 'organization_id', 'project_id', 'boundary'])?->boundary],
            'settings' => [
                'timezone' => $settings['timezone'], 'gps_warning_m' => (int) $settings['sample_gps_warning_m'], 'gps_accuracy_m' => $settings['field_gps_accuracy_m'], 'reading_limits' => $settings['field_reading_limits'],
                'limits_source' => $settings['field_limits_source'], 'keep_days' => (int) $settings['field_keep_days'], 'second_signature' => $settings['field_second_signature'], 'clock_s' => FieldChecks::CLOCK_S,
            ],
            'site_types' => array_map(fn (SiteType $t) => ['value' => $t->value, 'label' => $t->label(), 'environment' => $t->medium()?->value], SiteType::cases()),
            'photo_categories' => array_map(fn (FieldPhotoCategory $c) => ['value' => $c->value, 'label' => $c->label()], FieldPhotoCategory::cases()), 'note_choices' => FieldNote::CHOICES,
            // For the warning about a field ID that is used twice, and for labels that were printed before.
            'field_codes' => (object) Sample::query()->where('project_id', $project->id)->whereKeyNot($own)->whereNotNull('field_code')->latest('id')->limit(self::MOST)->pluck('sample_code', 'field_code')->all(),
            'free_codes' => TrackingCode::query()->where('project_id', $project->id)->where('status', TrackingCode::UNUSED)->latest('id')->limit(self::MOST)->pluck('code')->all(),
            'server_time' => now()->utc()->toIso8601String(),
        ];
    }

    /** Laboratory Analysts read what belongs to the samples they can see. */
    public function isLimited(ProjectAccess $access, int $project): bool
    {
        return ! $access->seesAll() && $access->roleIn($project)?->value === 'analyst';
    }

    /** @return array<string, mixed> */
    public function visit(Request $request, SamplingVisit $visit): array
    {
        $access = ProjectAccess::ofRequest($request);
        $at = fn (string $column) => $visit->{$column}?->toIso8601String();

        return [
            ...VisitResource::rows($request, collect([$visit]))[0],
            ...array_combine($times = ['started_at', 'paused_at', 'finished_at', 'locked_at', 'reopened_at', 'record_pdf_at'], array_map($at, $times)),
            'reopen_reason' => $visit->reopen_reason, 'revision' => $visit->field_revision, 'field_reasons' => (object) ($visit->field_reasons ?? []), 'record_pdf_status' => $visit->record_pdf_status,
            'requirements' => (object) ($visit->plan->field_requirements ?? []), 'environment' => $visit->plan->sample_environment->value,
            'can_collect' => $this->policy->collectVisible($access, $visit)->allowed(), 'can_manage' => $access->manages($visit->projectId()) && $access->may('field.manage') && $access->stoppedAs($visit->projectId()) === null,
        ];
    }

    /** @return list<array<string, mixed>> */
    public function sites(SamplingVisit $visit, bool $internal): array
    {
        $progress = $visit->siteProgress()->with('user:id,name')->get()->keyBy('sampling_site_id');

        return FieldChecks::sites($visit)->map(function (SamplingSite $s) use ($visit, $progress, $internal) {
            $its = $progress[$s->id] ?? null;

            return [
                ...$s->only(['id', 'site_code', 'site_name', 'version']), 'ref' => FieldText::ref($s), 'site_type' => $s->site_type->value, 'environment' => $s->sampling_environment->value, 'site_status' => $s->site_status->value,
                'latitude' => (float) $s->latitude, 'longitude' => (float) $s->longitude, 'accuracy' => $s->coordinate_accuracy === null ? null : (float) $s->coordinate_accuracy,
                'depths' => $s->depths->map(fn (SiteDepth $d) => ['measured_from' => $d->measured_from->value, 'min_m' => (float) $d->min_depth_m, 'max_m' => (float) $d->max_depth_m])->all(), 'planned_depths' => SiteService::depthText($s->depths),
                'directions' => $internal ? $s->access_directions : null,
                'proposed' => $s->proposed_in_visit_id === $visit->id ? ['reason' => $s->proposal_reason, 'decided_at' => $s->proposal_decided_at?->toIso8601String(), 'approved' => $s->proposal_decided_at !== null && $s->site_status !== SiteStatus::Archived, 'decision_reason' => $s->proposal_decision_reason] : null,
                'progress' => ['status' => ($its?->status ?? FieldSiteStatus::NotStarted)->value, 'reason' => $its?->reason, 'changed_at' => $its?->changed_at->toIso8601String(), 'by' => $its?->user->name],
            ];
        })->values()->all();
    }

    /** @return list<array<string, mixed>> */
    private function points(SamplingVisit $visit): array
    {
        return FieldChecks::points($visit)->map(fn (SamplingPlanPoint $p) => ['id' => $p->id, 'label' => $p->label, 'sampling_site_id' => $p->sampling_site_id])->values()->all();
    }

    /** @param  list<int>|null  $only  @return list<array<string, mixed>> */
    public function samples(SamplingVisit $visit, User $user, ?array $only = null): array
    {
        $visit->loadMissing('team');
        $access = ProjectAccess::for($user);
        $rows = Sample::query()->visibleTo($user)->where('sampling_visit_id', $visit->id)->when($only !== null, fn ($q) => $q->whereKey($only))
            ->with(['samplingSite' => fn ($q) => $q->withTrashed()->select(['id', 'organization_id', 'site_code', 'site_name', 'field_uuid']), 'collector:id,name', 'original:id,organization_id,sample_code,field_uuid', 'containers.holder:id,name', 'containers.code', 'readings'])
            ->orderBy('id')->get()->each->setRelation('visit', $visit);
        $people = User::query()->whereKey($rows->pluck('team_member_ids')->flatten()->filter()->unique())->pluck('name', 'id');

        return $rows->map(fn (Sample $s) => $this->sample($s, $people, $access))->all();
    }

    /** The names are those of the page of a sample, so the same form reads both. @return array<string, mixed> */
    private function sample(Sample $s, Collection $people, ProjectAccess $access): array
    {
        $n = fn (mixed $value) => $value === null ? null : (float) $value;
        $clock = fn (?string $time) => $time === null ? null : substr($time, 0, 5);

        return [
            'id' => $s->id, 'ref' => FieldText::ref($s), 'uuid' => $s->field_uuid, 'version' => $s->version, 'sample_code' => $s->sample_code, 'field_code' => $s->field_code, 'status' => $s->status->value,
            'sampling_site' => $s->samplingSite === null ? null : [...$s->samplingSite->only(['id', 'site_code', 'site_name']), 'ref' => FieldText::ref($s->samplingSite)], 'sampling_visit' => ['id' => $s->sampling_visit_id], 'point_id' => $s->sampling_plan_point_id,
            'sample_type' => $s->sample_type->value, 'qc_kind' => $s->qc_kind->value, 'related' => $s->original === null ? [] : [['relation' => 'original', 'id' => $s->original->id, 'sample_code' => $s->original->sample_code, 'ref' => FieldText::ref($s->original)]],
            'collection_kind' => $s->collection_kind, 'composite_count' => $s->composite_count, 'composite_parts' => $s->composite_parts ?? [], 'collection_method' => $s->collection_method, 'weather' => $s->weather, 'notes' => $s->sample_description,
            'planned_date' => $s->planned_date?->toDateString(), 'planned_time' => $clock($s->planned_time), 'collection_date' => $s->collection_date?->toDateString(), 'collection_time' => $clock($s->collection_time),
            'time_unknown_reason' => $s->time_unknown_reason, 'collected_timezone' => $s->collected_timezone, 'collected_at' => $s->collected_at?->toIso8601String(), 'received_at' => $s->entered_at?->toIso8601String(),
            'collector' => $s->collector?->only(['id', 'name']), 'team' => collect($s->team_member_ids ?? [])->map(fn (int $id) => ['id' => $id, 'name' => $people[$id] ?? null])->all(),
            'details' => (object) ($s->type_details ?? []), 'is_filtered' => $s->is_filtered, 'filtered_where' => $s->filtered_where, 'filter_pore_um' => $n($s->filter_pore_um),
            'depth_top' => $n($s->sample_depth), 'depth_bottom' => $n($s->depth_bottom), 'depth_unit' => $s->depth_unit, 'depth_reference' => $s->depth_reference?->value,
            'latitude' => $n($s->latitude), 'longitude' => $n($s->longitude), 'gps_accuracy' => $n($s->gps_accuracy), 'gps_source' => $s->gps_source, 'gps_altitude' => $n($s->gps_altitude), 'gps_captured_at' => $s->gps_captured_at?->toIso8601String(), 'site_distance_m' => $s->site_distance_m,
            'unplanned_reason' => $s->unplanned_reason, 'field_reasons' => (object) ($s->field_reasons ?? []), 'holding_ends_at' => $s->holding_ends_at?->toIso8601String(), 'holding_not_set' => $this->holding->notSetFor($s),
            'containers' => $s->containers->map(fn (SampleContainer $c) => [...array_diff_key(SampleDetailResource::container($c->setRelation('preserver', null)), ['preserver' => 0]), 'ref' => FieldText::ref($c), 'code' => $c->code?->code])->all(),
            'readings' => $s->readings->map(fn (SampleReading $r) => ['parameter' => $r->parameter->value, 'value' => (float) $r->value, 'unit' => $r->unit, 'instrument' => $r->instrument, 'measured_at' => $r->measured_at?->toIso8601String()])->all(),
            'can_update' => $s->status !== SampleStatus::Cancelled && $this->policy->abilities($access, $s)['update'],
        ];
    }

    /** @return Collection<int, array<string, mixed>> */
    public function notes(SamplingVisit $visit): Collection
    {
        $rows = $visit->fieldNotes()->with('user:id,name')->get();
        $names = $rows->pluck('uuid', 'id');

        return $rows->toBase()->map(fn (FieldNote $n) => [
            'id' => $n->id, 'uuid' => $n->uuid, 'kind' => $n->kind, 'parent' => $names[$n->parent_id] ?? null, 'site_id' => $n->sampling_site_id, 'sample_id' => $n->sample_id, 'user' => $n->user->only(['id', 'name']),
            'body' => $n->body, 'choices' => (object) ($n->choices ?? []), 'mark' => $n->mark, 'written_at' => $n->written_at->toIso8601String(), 'received_at' => $n->created_at->toIso8601String(),
            'closed_at' => $n->closed_at?->toIso8601String(), 'version' => $n->version,
        ]);
    }

    /** @return Collection<int, array<string, mixed>> */
    public function photos(SamplingVisit $visit): Collection
    {
        return $visit->fieldPhotos()->with('user:id,name')->get()->toBase()->map(fn (Attachment $p) => [
            'id' => $p->id, 'uuid' => $p->field_uuid, 'site_id' => $p->attachable_type === 'sampling_site' ? $p->attachable_id : null, 'sample_id' => $p->attachable_type === 'sample' ? $p->attachable_id : null,
            'category' => $p->field_category->value, 'source' => $p->photo_source, 'caption' => $p->description, 'captured_at' => $p->captured_at?->toIso8601String(), 'received_at' => $p->created_at->toIso8601String(),
            'latitude' => $p->latitude === null ? null : (float) $p->latitude, 'longitude' => $p->longitude === null ? null : (float) $p->longitude, 'gps_accuracy' => $p->gps_accuracy === null ? null : (float) $p->gps_accuracy,
            'user' => $p->user->only(['id', 'name']), 'sha256' => $p->original_sha256,
        ]);
    }

    /** Never the picture: it has an address of its own, and not everybody may open it. @return list<array<string, mixed>> */
    public function signatures(SamplingVisit $visit): array
    {
        return $visit->signatures()->with('user:id,name')->get()->map(fn (FieldSignature $s) => [
            'id' => $s->id, 'uuid' => $s->uuid, 'role' => $s->role, 'printed_name' => $s->printed_name, 'user' => $s->user?->only(['id', 'name']), 'verified' => $s->user_id !== null, 'method' => $s->method, 'has_image' => $s->image_path !== null,
            'signed_at' => $s->signed_at->toIso8601String(), 'received_at' => $s->created_at->toIso8601String(), 'fingerprint' => $s->fingerprint, 'revision' => $s->revision, 'status' => $s->status,
        ])->all();
    }

    /** @return Collection<int, array<string, mixed>> */
    public function problems(SamplingVisit $visit): Collection
    {
        return $visit->problems()->get()->toBase()->map(fn (FieldValidationResult $r) => ['id' => $r->id, 'rule' => $r->rule, 'level' => $r->level, 'field' => $r->field, 'message' => $r->message, 'reason' => $r->reason, 'sample_id' => $r->sample_id, 'site_id' => $r->sampling_site_id]);
    }
}

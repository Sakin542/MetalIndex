<?php

namespace App\Services\Samples;

use App\Enums\DepthReference;
use App\Enums\FieldReading;
use App\Enums\QcKind;
use App\Enums\SampleStatus;
use App\Enums\SampleType;
use App\Models\PreservationRule;
use App\Models\Project;
use App\Models\Sample;
use App\Models\SamplingSite;
use App\Models\SamplingVisit;
use App\Models\User;
use App\Services\Organizations\OrganizationSettingsService;
use App\Services\Sites\SiteService;
use App\Support\Samples\SampleLists;
use App\Support\Tenancy\TenantContext;

/** What the form, the filters and the board offer. The lists of types, fields and statuses are only kept on the server. */
class SampleOptions
{
    public function __construct(private readonly OrganizationSettingsService $settings, private readonly HoldingTimes $holding) {}

    /** @return array<string, mixed> */
    public function general(): array
    {
        $settings = $this->settings->all(TenantContext::current()->organization());
        $named = fn (array $cases) => array_map(fn ($case) => ['value' => $case->value, 'label' => $case->label()], $cases);

        return [
            'types' => array_map(fn (SampleType $t) => [
                'value' => $t->value, 'label' => $t->label(), 'code' => $t->code(), 'offered' => in_array($t, SampleType::OFFERED, true), 'group' => $t->medium()->value, 'water' => $t->isWater(),
                'fields' => array_map(fn (string $key, array $field) => ['key' => $key, ...$field], array_keys($t->fields()), $t->fields()),
                'depth_references' => array_column($t->depthReferences(), 'value'), 'needs_depth' => SampleChecks::needsDepth($t),
            ], SampleType::cases()),
            'statuses' => array_map(fn (SampleStatus $s) => [
                'value' => $s->value, 'label' => $s->label(), 'by_hand' => in_array($s, SampleStatus::BY_HAND, true), 'needs_reason' => $s->needsReason(),
                'next' => array_column(array_filter($s->next(), fn (SampleStatus $n) => in_array($n, SampleStatus::BY_HAND, true)), 'value'),
            ], SampleStatus::cases()),
            'qc_kinds' => array_map(fn (QcKind $k) => ['value' => $k->value, 'label' => $k->label(), 'blank' => $k->isBlank()], QcKind::cases()),
            'readings' => array_map(fn (FieldReading $r) => ['value' => $r->value, 'label' => $r->label(), 'units' => $r->units()], FieldReading::cases()),
            'depth_references' => $named(DepthReference::cases()),
            'containers' => SampleLists::CONTAINERS, 'units' => SampleLists::UNITS, 'conditions' => SampleLists::CONDITIONS, 'preservations' => SampleLists::PRESERVATIONS, 'filtered_where' => SampleLists::FILTERED_WHERE,
            'max_containers' => SampleLists::MAX_CONTAINERS, 'timezone' => $settings['timezone'], 'holding_warning_hours' => (int) $settings['holding_warning_hours'], 'safety_procedure_url' => $settings['safety_procedure_url'],
        ];
    }

    /** @return array<string, mixed> */
    public function ofProject(User $user, Project $project): array
    {
        $visits = SamplingVisit::query()->visibleTo($user)->whereHas('plan', fn ($q) => $q->where('project_id', $project->id))->with(['plan:id,organization_id,name', 'team'])->orderByDesc('start_date')->limit(200)->get();
        $rules = array_map(fn (SampleType $t) => $this->holding->rules($t, $project->id)->map(self::rule(...))->all(), array_column(SampleType::OFFERED, null, 'value'));

        return [
            ...$this->general(),
            'project' => $project->only(['id', 'name', 'project_code']),
            'sites' => SamplingSite::query()->where('project_id', $project->id)->current()->with('depths')->orderBy('site_code')->limit(2000)->get(['id', 'organization_id', 'project_id', 'site_code', 'site_name', 'sampling_environment', 'latitude', 'longitude'])
                ->map(fn (SamplingSite $s) => [...$s->only(['id', 'site_code', 'site_name']), 'environment' => $s->sampling_environment->value, 'latitude' => (float) $s->latitude, 'longitude' => (float) $s->longitude, 'planned_depths' => SiteService::depthText($s->depths)])->all(),
            'members' => $project->members()->orderBy('name')->get(['users.id', 'users.name'])->map->only(['id', 'name'])->all(),
            'visits' => $visits->map(fn (SamplingVisit $v) => ['id' => $v->id, 'plan' => $v->plan->name, 'start_date' => $v->start_date->toDateString(), 'end_date' => $v->end_date->toDateString(), 'status' => $v->status->value, 'team' => $v->team->pluck('user_id')->all()])->all(),
            // For a duplicate: the newest normal samples.
            'originals' => Sample::query()->visibleTo($user)->environmental()->where('project_id', $project->id)->latest('id')->limit(200)->get(['id', 'sample_code', 'field_code', 'sample_type'])
                ->map(fn (Sample $s) => ['id' => $s->id, 'sample_code' => $s->sample_code, 'field_code' => $s->field_code, 'sample_type' => $s->sample_type->value])->all(),
            'rules' => $rules, 'holding_not_set' => array_map(fn (SampleType $t) => $this->holding->notSet($t, $project->id), array_column(SampleType::OFFERED, null, 'value')),
        ];
    }

    /** @return array<string, mixed> */
    public static function rule(PreservationRule $rule): array
    {
        return [
            ...$rule->only(['id', 'series', 'version', 'is_active', 'containers', 'preservation_method', 'preservation_chemical', 'holding_hours', 'source', 'source_url', 'heavy_metal_id']),
            'sample_type' => $rule->sample_type->value, 'metal' => $rule->heavyMetal?->symbol, 'is_form' => $rule->heavyMetal?->isForm() ?? false,
            'max_ph' => $rule->max_ph === null ? null : (float) $rule->max_ph, 'max_temperature' => $rule->max_temperature === null ? null : (float) $rule->max_temperature,
        ];
    }
}

<?php

namespace App\Http\Controllers\Api\V1\Samples;

use App\Enums\OrganizationPermission;
use App\Enums\SampleType;
use App\Http\Controllers\Api\V1\Research\ResearchController;
use App\Http\Responses\ApiResponse;
use App\Models\HeavyMetal;
use App\Models\PreservationRule;
use App\Rules\MetalChoice;
use App\Services\Access\ActivityLogger;
use App\Services\Samples\HoldingTimes;
use App\Services\Samples\SampleLive;
use App\Services\Samples\SampleOptions;
use App\Support\Samples\SampleLists;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;

/** Preservation rules and holding times of the organization. Everybody reads them; who changes the settings changes them. */
class PreservationRuleController extends ResearchController
{
    public function __construct(ActivityLogger $activity, private readonly HoldingTimes $holding, private readonly SampleLive $live)
    {
        parent::__construct($activity);
    }

    public function index(): JsonResponse
    {
        $this->requireView('samples.view');

        return ApiResponse::success(PreservationRule::query()->where('is_active', true)->with('heavyMetal:'.implode(',', HeavyMetal::BRIEF))->orderBy('sample_type')->orderBy('id')->get()->map(SampleOptions::rule(...))->all(), meta: [
            'can_manage' => $this->access()->organization->check(OrganizationPermission::ManageSettings)->allowed(),
            'metals' => HeavyMetal::query()->active()->orderBy('symbol')->get(HeavyMetal::BRIEF)->map->only(['id', 'symbol', 'name', 'parent_id'])->all(),
            'types' => array_map(fn (SampleType $t) => ['value' => $t->value, 'label' => $t->label()], SampleType::OFFERED), 'containers' => SampleLists::CONTAINERS, 'preservations' => SampleLists::PRESERVATIONS,
        ]);
    }

    public function store(Request $request): JsonResponse
    {
        return $this->save($request, null);
    }

    /** The old version stays, so it can be seen which rule was used at the time. */
    public function update(Request $request, PreservationRule $rule): JsonResponse
    {
        return $this->save($request, $rule);
    }

    public function destroy(PreservationRule $rule): JsonResponse
    {
        $this->access()->organization->check(OrganizationPermission::ManageSettings)->authorize();
        DB::transaction(function () use ($rule) {
            PreservationRule::query()->where('series', $rule->series)->where('is_active', true)->get()->each->update(['is_active' => false]);
            $this->activity->log('samples', 'preservation_rule_removed', "Removed the preservation rule for {$this->name($rule)}", old: $this->words($rule));
        });
        $this->spread([$rule->sample_type], $rule);

        return ApiResponse::success(message: 'Rule removed.');
    }

    private function save(Request $request, ?PreservationRule $old): JsonResponse
    {
        $this->access()->organization->check(OrganizationPermission::ManageSettings)->authorize();
        $values = $request->validate([
            'sample_type' => ['required', Rule::in(array_column(SampleType::OFFERED, 'value'))], 'heavy_metal_id' => ['nullable', 'integer', MetalChoice::active([$old?->heavy_metal_id])],
            'containers' => ['nullable', 'array', 'list'], 'containers.*' => ['distinct', Rule::in(SampleLists::CONTAINERS)],
            'preservation_method' => ['nullable', Rule::in(SampleLists::PRESERVATIONS)], 'preservation_chemical' => ['nullable', 'string', 'max:100'],
            'max_ph' => ['nullable', 'numeric', 'between:0,14'], 'max_temperature' => ['nullable', 'numeric', 'between:-200,60'], 'holding_hours' => ['nullable', 'integer', 'between:1,87600'],
            'source' => ['required', 'string', 'max:500'], 'source_url' => ['nullable', 'url:https,http', 'max:500'],
        ], ['source.required' => 'Name the method or document this rule comes from.']);

        $rule = DB::transaction(function () use ($values, $old) {
            $last = $old === null ? null : PreservationRule::query()->where('series', $old->series)->lockForUpdate()->orderByDesc('version')->first();
            $last?->update(['is_active' => false]);
            $rule = PreservationRule::query()->create([...$values, 'series' => $last->series ?? (string) Str::uuid(), 'version' => ($last->version ?? 0) + 1, 'created_by' => $this->user()->getKey()]);
            $this->activity->log('samples', 'preservation_rule_saved', "Saved the preservation rule for {$this->name($rule)}, version {$rule->version}", old: $last === null ? null : $this->words($last), new: $this->words($rule));

            return $rule;
        });
        $this->spread(array_unique(array_filter([$old?->sample_type, $rule->sample_type]), SORT_REGULAR), $old, $rule);

        return $old === null ? ApiResponse::created(SampleOptions::rule($rule), 'Rule saved.') : ApiResponse::success(SampleOptions::rule($rule), 'Rule saved as a new version.');
    }

    /** The samples that still wait get their new end. @param  array<SampleType>  $types */
    private function spread(array $types, ?PreservationRule ...$rules): void
    {
        // For a form like chromium VI "not set" can change where the end itself does not.
        $forms = collect($rules)->map(fn (?PreservationRule $rule) => $rule?->heavyMetal)->filter(fn (?HeavyMetal $metal) => $metal?->isForm())->unique('id');
        $projects = $forms->flatMap(fn (HeavyMetal $form) => $this->holding->projectsWith($form->id))->all();
        foreach ($types as $type) {
            $projects = [...$projects, ...$this->holding->refresh($type)->keys()->all()];
        }
        array_map($this->live->many(...), array_unique($projects));
    }

    private function name(PreservationRule $rule): string
    {
        return "{$rule->sample_type->label()} and ".($rule->heavyMetal->symbol ?? 'all metals');
    }

    /** @return array<string, mixed> */
    private function words(PreservationRule $rule): array
    {
        return array_filter([...$rule->only(['preservation_method', 'preservation_chemical', 'max_ph', 'max_temperature', 'holding_hours', 'source', 'source_url']), 'containers' => implode(', ', $rule->containers ?? [])], fn ($v) => $v !== null && $v !== '');
    }
}

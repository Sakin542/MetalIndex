<?php

namespace App\Http\Requests\Sampling;

use App\Enums\EnvironmentalMedium;
use App\Enums\FieldPhotoCategory;
use App\Enums\QcKind;
use App\Enums\SamplingMethod;
use App\Http\Requests\ApiRequest;
use App\Models\SamplingPlan;
use App\Support\Sampling\PlanSettings;
use App\Support\Sampling\Shapes;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;

/**
 * POST /projects/{project}/sampling-plans, and PUT /sampling-plans/{plan} with the version
 * the form was opened with; there every field may be left out.
 */
class SavePlanRequest extends ApiRequest
{
    /** Said before the form is checked. */
    public function authorize(): bool
    {
        $plan = $this->route('plan');
        $plan === null
            ? Gate::authorize('create', (new SamplingPlan)->fill(['project_id' => $this->route('project')->getKey()]))
            : Gate::authorize('update', $plan);

        return true;
    }

    public function rules(): array
    {
        $plan = $this->route('plan');
        $needed = $plan === null ? ['required'] : ['sometimes', 'required'];

        return [
            'name' => [...$needed, 'string', 'max:255'],
            'objective' => ['sometimes', 'nullable', 'string', 'max:5000'],
            'sample_environment' => [...$needed, Rule::enum(EnvironmentalMedium::class)],
            'method' => [...$needed, Rule::enum(SamplingMethod::class)],
            'area_source' => ['sometimes', 'nullable', Rule::in(['study_area', 'drawn', 'uploaded'])],
            // Checked by App\Support\Sampling\Shapes
            'area' => ['sometimes', 'nullable', 'array'],
            'line' => ['sometimes', 'nullable', 'array'],
            'settings' => ['sometimes', 'array'],
            ...PlanSettings::rules($this->plannedMethod()),
            'target_points' => ['sometimes', 'nullable', 'integer', 'between:1,5000'],
            'target_density' => ['sometimes', 'nullable', 'numeric', 'between:0.0001,1000000'],
            'target_density_source' => ['nullable', 'required_with:target_density', 'string', 'max:500'],
            'assumptions' => ['sometimes', 'nullable', 'string', 'max:5000'],
            // What the field work of each visit has to bring back.
            'field_requirements' => ['sometimes', 'nullable', 'array:qc,photos'],
            'field_requirements.qc' => ['nullable', 'array:'.implode(',', array_diff(QcKind::values(), [QcKind::Normal->value]))], 'field_requirements.qc.*' => ['nullable', 'integer', 'between:0,100'],
            'field_requirements.photos' => ['nullable', 'array', 'list'], 'field_requirements.photos.*' => [Rule::enum(FieldPhotoCategory::class), 'distinct'],
            ...($plan === null ? [] : ['version' => ['required', 'integer'], 'remove_points' => ['sometimes', 'boolean']]),
        ];
    }

    public function messages(): array
    {
        return ['target_density_source.required_with' => 'Say where the target density comes from, e.g. a guideline or a paper.'];
    }

    public function attributes(): array
    {
        return ['settings.count' => 'number of points', 'settings.spacing' => 'spacing', 'settings.rotation' => 'rotation', 'settings.min_distance' => 'minimum distance', 'settings.seed' => 'seed', 'settings.minimum' => 'minimum per stratum', 'settings.max_attempts' => 'number of attempts', 'settings.offset' => 'start', 'settings.start_point.0' => 'longitude of the start', 'settings.start_point.1' => 'latitude of the start'];
    }

    /** @return array<string, mixed> */
    public function values(): array
    {
        $values = $this->safe()->except(['version', 'remove_points']);
        // validated() drops keys of shapes without a rule of their own.
        isset($values['area']) && $values['area'] = Shapes::area($this->input('area'));
        isset($values['line']) && $values['line'] = Shapes::line($this->input('line'));
        $this->has('settings') && $values['settings'] = PlanSettings::clean($this->plannedMethod(), $values['settings'] ?? []);
        if (array_key_exists('field_requirements', $values)) {
            $needs = $values['field_requirements'] ?? [];
            $values['field_requirements'] = array_filter(['qc' => array_map(intval(...), array_filter($needs['qc'] ?? [])), 'photos' => $needs['photos'] ?? []]) ?: null;
        }
        // Settings of another method mean nothing.
        isset($values['method']) && ! isset($values['settings']) && $this->route('plan')?->method !== $this->plannedMethod() && $values['settings'] = [];
        array_key_exists('target_density', $values) && $values['target_density'] === null && $values['target_density_source'] = null;

        return $values;
    }

    private function plannedMethod(): SamplingMethod
    {
        return SamplingMethod::tryFrom((string) $this->scalarInput('method')) ?? $this->route('plan')?->method ?? SamplingMethod::Manual;
    }
}

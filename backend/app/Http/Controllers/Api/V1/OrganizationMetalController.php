<?php

namespace App\Http\Controllers\Api\V1;

use App\Enums\ConcentrationUnit;
use App\Enums\MetalField;
use App\Enums\MetalState;
use App\Enums\OrganizationPermission;
use App\Enums\SampleType;
use App\Http\Controllers\Api\V1\Research\ResearchController;
use App\Http\Requests\Metal\ListMetalsRequest;
use App\Http\Requests\Metal\SaveMetalRequest;
use App\Http\Resources\MetalResource;
use App\Http\Responses\ApiResponse;
use App\Models\HeavyMetal;
use App\Models\OrganizationMetal;
use App\Repositories\MetalRepository;
use App\Rules\MetalChoice;
use App\Services\Access\ActivityLogger;
use App\Services\Metals\MetalHistory;
use App\Services\Metals\MetalSettings;
use App\Services\Metals\MetalUsage;
use App\Services\MetalService;
use App\Services\Units\UnitConverter;
use App\Services\Units\UnitPreferences;
use App\Support\Csv;
use App\Support\Metals\MetalAction;
use App\Support\Metals\MetalForm;
use App\Support\Metals\PeriodicTable;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * /api/v1/organization-metals: the metals as one organization works with them, the standard
 * ones and its own. Everybody in it reads them; MetalPolicy says who does more.
 */
class OrganizationMetalController extends ResearchController
{
    public const MAX_COMPARED = 4;

    public function __construct(ActivityLogger $activity, private readonly MetalService $metals, private readonly MetalRepository $list, private readonly MetalUsage $usage, private readonly MetalSettings $settings, private readonly UnitPreferences $units)
    {
        parent::__construct($activity);
    }

    public function index(ListMetalsRequest $request): JsonResponse
    {
        $counts = $this->usage->counts($this->access());
        $page = $this->list->paginate($request->filters(), $request->perPage(), fn () => self::used($counts));

        return ApiResponse::success($this->rows($page->getCollection(), $counts), 'Metals retrieved successfully', meta: [
            'current_page' => $page->currentPage(), 'per_page' => $page->perPage(), 'total' => $page->total(), 'last_page' => $page->lastPage(), 'from' => $page->firstItem(), 'to' => $page->lastItem(),
            'can' => $this->abilities(),
        ]);
    }

    /** Everything a selector, a form or a filter offers. Drafts are not offered anywhere; archived metals only name old records. */
    public function options(): JsonResponse
    {
        $settings = $this->settings->all();
        $metals = $this->list->query()->whereNot('state', MetalState::Draft)->get();

        return ApiResponse::success([
            'metals' => $metals->map(fn (HeavyMetal $m) => [
                ...$m->only(['id', 'symbol', 'name', 'name_bn', 'cas_number', 'parent_id', 'version']), 'type' => $m->type->value, 'state' => $m->state->value, 'is_standard' => $m->isStandard(), 'is_form' => $m->isForm(),
                'verified' => $m->isStandard() || $m->verified_at !== null, 'favourite' => $settings->get($m->id)->is_favourite ?? false, 'units' => $this->units->of($m),
            ])->all(),
            'groups' => $this->settings->groups(), 'can' => $this->abilities(),
            ...MetalForm::options(),
        ]);
    }

    /** The 118 elements, for the form of a new metal. */
    public function elements(): JsonResponse
    {
        return ApiResponse::success(PeriodicTable::all());
    }

    public function show(HeavyMetal $metal): JsonResponse
    {
        return $this->answer($metal);
    }

    /** GET organization-metals/compare?ids[]=1&ids[]=2 */
    public function compare(Request $request): JsonResponse
    {
        $ids = $request->validate(['ids' => ['required', 'array', 'list', 'min:1', 'max:'.self::MAX_COMPARED], 'ids.*' => ['integer', 'distinct']], ['ids.max' => 'At most '.self::MAX_COMPARED.' metals can be compared.'])['ids'];
        $metals = $this->list->query()->with('forms:id,organization_id,parent_id,symbol,name,state')->whereKey($ids)->get();
        $metals->count() === count($ids) || abort(404);
        $counts = $this->usage->counts($this->access());

        return ApiResponse::success($metals->sortBy(fn (HeavyMetal $m) => array_search($m->id, array_map(intval(...), $ids), true))->values()
            ->map(fn (HeavyMetal $m) => [...$this->rows(collect([$m]), $counts)[0], 'limits' => $this->usage->of($m, $this->access())['limits']])->all());
    }

    public function store(SaveMetalRequest $request): JsonResponse
    {
        $metal = $this->metals->create($this->user(), $request->metal());

        return ApiResponse::created($this->one($metal), $metal->state === MetalState::Draft ? 'Draft saved. Somebody who adds metals has to accept it.' : 'Metal added.');
    }

    public function update(SaveMetalRequest $request, HeavyMetal $metal): JsonResponse
    {
        return $this->answer($this->metals->update($this->user(), $metal, $request->metal()), 'Metal saved.');
    }

    public function accept(Request $request, HeavyMetal $metal): JsonResponse
    {
        return $this->answer($this->metals->accept($this->user(), $metal, MetalAction::values($request, false)), 'Draft accepted. The metal can be chosen now.');
    }

    public function verify(Request $request, HeavyMetal $metal): JsonResponse
    {
        return $this->answer($this->metals->verify($this->user(), $metal, MetalAction::values($request, false)), 'Metal confirmed.');
    }

    public function archive(Request $request, HeavyMetal $metal): JsonResponse
    {
        return $this->answer($this->metals->archive($this->user(), $metal, MetalAction::values($request, true)), 'Metal archived. Old records keep it.');
    }

    public function restore(Request $request, HeavyMetal $metal): JsonResponse
    {
        return $this->answer($this->metals->restore($this->user(), $metal, MetalAction::values($request, true)), 'Metal restored.');
    }

    public function destroy(Request $request, HeavyMetal $metal): JsonResponse
    {
        $this->metals->delete($this->user(), $metal, $metal->isStandard() ? [] : MetalAction::values($request, true));

        return ApiResponse::success(message: 'Metal deleted.');
    }

    public function history(HeavyMetal $metal, MetalHistory $history): JsonResponse
    {
        return ApiResponse::success($history->of($metal));
    }

    public function usage(HeavyMetal $metal): JsonResponse
    {
        return ApiResponse::success($this->usage->of($metal, $this->access()));
    }

    /** PUT organization-metals/{metal}/settings {is_favourite, display_units, version}: only for this organization */
    public function saveSettings(Request $request, HeavyMetal $metal): JsonResponse
    {
        $this->access()->organization->check(OrganizationPermission::ManageSettings)->authorize();
        $values = $request->validate([
            'is_favourite' => ['sometimes', 'boolean'], 'display_units' => ['sometimes', 'nullable', 'array:'.implode(',', array_column(SampleType::OFFERED, 'value'))], 'version' => ['required', 'integer'],
            ...collect(SampleType::OFFERED)->mapWithKeys(fn (SampleType $t) => ["display_units.{$t->value}" => ['nullable', Rule::in(UnitPreferences::offered($t, $metal->atomic_mass !== null))]])->all(),
        ]);
        $this->settings->save($this->user(), $metal, $values);

        return ApiResponse::success($this->one($metal), 'Saved for your organization.');
    }

    /** PUT organization-metals/order {ids, before}: the first ones, in this order; the others follow by atomic number. before: the order the person started from */
    public function order(Request $request): JsonResponse
    {
        $this->access()->organization->check(OrganizationPermission::ManageSettings)->authorize();
        $values = $request->validate(['ids' => ['present', 'array', 'list', 'max:500', MetalChoice::any()], 'ids.*' => ['integer', 'distinct'], 'before' => ['present', 'array', 'list', 'max:500'], 'before.*' => ['integer']]);
        $this->settings->order($this->user(), array_map(intval(...), $values['ids']), array_map(intval(...), $values['before']));

        return ApiResponse::success(message: 'Order saved for your organization.');
    }

    /** GET organization-metals/{metal}/convert: with the decimals and the molar mass of the server, never in the browser. */
    public function convert(Request $request, HeavyMetal $metal): JsonResponse
    {
        $v = $request->validate([
            'value' => ['required', 'string', 'max:40', 'regex:/^\d{1,20}(\.\d{1,18})?$/D'], 'from' => ['required', 'string', 'max:10'], 'to' => ['required', 'string', 'max:10'],
            'from_basis' => ['nullable', Rule::in(array_keys(UnitConverter::BASES))], 'to_basis' => ['nullable', Rule::in(array_keys(UnitConverter::BASES))],
        ], ['value.regex' => 'Enter a number like 0.05.']);
        $mass = $metal->values()->where('field', MetalField::AtomicWeight)->first();

        return ApiResponse::success([
            'value' => UnitConverter::convert($v['value'], $v['from'], $v['to'], $v['from_basis'] ?? null, $v['to_basis'] ?? null, $mass?->value), 'unit' => $v['to'],
            'molar_mass' => in_array(ConcentrationUnit::MicromolePerLitre->value, [$v['from'], $v['to']], true) ? $mass?->parts() : null,
        ]);
    }

    /** The list with its filters and the source of every value. */
    public function export(ListMetalsRequest $request): StreamedResponse
    {
        $counts = $this->usage->counts($this->access());
        $metals = $this->list->query($request->filters(), fn () => self::used($counts))->limit(5000)->get();
        $parts = ['' => 'value', '_note' => 'note', '_source' => 'source_name', '_source_link' => 'source_url', '_source_version' => 'source_version', '_checked_on' => 'checked_on'];
        $header = ['symbol', 'name', 'name_bn', 'type', 'form_of', 'list', 'state', 'verified'];
        foreach (MetalField::cases() as $field) {
            array_push($header, ...array_map(fn (string $end) => $field->value.$end, array_keys($parts)));
        }
        $rows = $metals->map(function (HeavyMetal $m) use ($parts) {
            $row = [$m->symbol, $m->name, $m->name_bn, $m->type->description(), $m->parent?->symbol, $m->isStandard() ? 'Standard' : 'Custom', $m->state->label(), $m->isStandard() ? 'Standard' : ($m->verified_at === null ? 'Not verified' : 'Verified by organization')];
            foreach (MetalField::cases() as $field) {
                $values = $m->values->where('field', $field)->map->parts();
                foreach ($parts as $part) {
                    $row[] = $values->isEmpty() ? ($part === 'value' ? 'Not set' : '') : $values->map(fn (array $v) => ($part === 'value' && $v['subject'] !== '' ? "{$v['subject']}: " : '').$v[$part])->implode(' | ');
                }
            }

            return $row;
        })->all();
        $this->activity->log('metals', 'metals_exported', "Exported {$metals->count()} metals", new: array_filter($request->filters(), fn ($v) => $v !== null) ?: null);

        return Csv::download('metals-'.now()->toDateString().'.csv', $header, $rows);
    }

    private function answer(HeavyMetal $metal, string $message = 'Metal retrieved successfully'): JsonResponse
    {
        return ApiResponse::success($this->one($metal), $message);
    }

    /** @return array<string, mixed> */
    private function one(HeavyMetal $metal): array
    {
        $fresh = $this->list->query()->with('forms:id,organization_id,parent_id,symbol,name,state')->findOrFail($metal->id);

        // Whether the form still lets somebody change what the metal is.
        return [...$this->rows(collect([$fresh]), $this->usage->counts($this->access()))[0], 'locked' => ! $fresh->isStandard() && $this->usage->keeps($fresh) !== []];
    }

    /** @param  Collection<int, HeavyMetal>  $metals  @param  array<int, array<string, int>>  $counts  @return list<array<string, mixed>> */
    private function rows(Collection $metals, array $counts): array
    {
        $settings = $this->settings->all();

        return $metals->map(function (HeavyMetal $m) use ($counts, $settings) {
            /** @var OrganizationMetal|null $own */
            $own = $settings->get($m->id);

            return [
                ...(new MetalResource($m))->resolve(), 'counts' => $counts[$m->id] ?? MetalUsage::NONE, 'can' => MetalResource::can($m), 'display_units' => $this->units->of($m),
                'settings' => ['is_favourite' => $own->is_favourite ?? false, 'position' => $own?->position, 'display_units' => $own->display_units ?? [], 'version' => $own->version ?? 0],
            ];
        })->values()->all();
    }

    /** @return array<string, bool> */
    private function abilities(): array
    {
        return [
            'create' => Gate::allows('create', HeavyMetal::class), 'propose' => Gate::allows('propose', HeavyMetal::class),
            'manage_settings' => $this->access()->organization->check(OrganizationPermission::ManageSettings)->allowed(),
        ];
    }

    /** @param  array<int, array<string, int>>  $counts  @return list<int> */
    private static function used(array $counts): array
    {
        return array_keys(array_filter($counts, fn (array $c) => $c['projects'] + $c['samples'] + $c['results'] > 0));
    }
}

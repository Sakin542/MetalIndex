<?php

namespace App\Http\Controllers\Api\V1\Laboratory;

use App\Enums\LaboratoryRole;
use App\Enums\LaboratoryState;
use App\Enums\LaboratoryType;
use App\Enums\SampleType;
use App\Http\Requests\Laboratory\SaveLaboratoryRequest;
use App\Http\Resources\Laboratory\LaboratoryResource;
use App\Http\Responses\ApiResponse;
use App\Models\HeavyMetal;
use App\Models\Laboratory;
use App\Models\LaboratoryStateChange;
use App\Models\OrganizationMember;
use App\Models\User;
use App\Rules\MetalChoice;
use App\Services\Access\ActivityLogger;
use App\Services\Laboratory\Capabilities;
use App\Services\Laboratory\Laboratories;
use App\Services\Laboratory\LaboratoryDashboard;
use App\Services\Laboratory\LaboratoryReports;
use App\Services\Laboratory\Methods;
use App\Services\Laboratory\VirusScan;
use App\Services\Organizations\OrganizationSettingsService;
use App\Support\CommonRules;
use App\Support\Tenancy\TenantContext;
use App\Support\Tenancy\TenantFiles;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Symfony\Component\HttpFoundation\Response;

/** Laboratories: their profile, their state and what they can measure. */
class LaboratoryController extends LaboratoryPages
{
    public function __construct(ActivityLogger $activity, private readonly Laboratories $service)
    {
        parent::__construct($activity);
    }

    /** GET laboratories?search=&status=&type= */
    public function index(Request $request): JsonResponse
    {
        $access = $this->laboratories();
        $f = $request->validate(['search' => ['nullable', 'string', 'max:100'], 'status' => ['nullable', Rule::enum(LaboratoryState::class)], 'type' => ['nullable', Rule::enum(LaboratoryType::class)], 'page' => ['nullable', 'integer', 'min:1'], 'per_page' => ['nullable', ...CommonRules::perPage()]]);
        $page = Laboratory::query()->visibleTo($this->user())->withCount(['openMembers', 'instruments', 'methods'])
            ->when($f['search'] ?? null, fn ($q, $text) => $q->where(fn ($any) => $any->whereLike('name', "%{$text}%")->orWhereLike('name_bn', "%{$text}%")->orWhereLike('laboratory_code', "%{$text}%")->orWhereLike('city', "%{$text}%")))
            ->when($f['status'] ?? null, fn ($q, $v) => $q->where('status', $v))->when($f['type'] ?? null, fn ($q, $v) => $q->where('type', $v))->orderBy('name')->orderBy('id')->paginate((int) ($f['per_page'] ?? 25));

        return $this->answer(LaboratoryResource::collection($page)->resolve(), meta: [...self::page($page), 'can_create' => $access->runs()]);
    }

    /** GET laboratory-options: what the forms offer */
    public function options(OrganizationSettingsService $settings): JsonResponse
    {
        $access = $this->laboratories();
        $manages = $access->runs() || collect($access->access->laboratoryRoles())->contains(LaboratoryRole::Manager);
        $all = fn (array $cases) => array_map(fn ($c) => ['value' => $c->value, 'label' => $c->label()], $cases);
        $s = $settings->all(TenantContext::current()->organization());

        return $this->answer([
            'types' => $all(LaboratoryType::cases()), 'roles' => $all(LaboratoryRole::cases()), 'states' => $all(LaboratoryState::cases()), 'sample_types' => array_map(fn (SampleType $t) => ['value' => $t->value, 'label' => $t->label(), 'water' => $t->isWater()], SampleType::OFFERED),
            'metals' => HeavyMetal::query()->active()->inOrder()->get(HeavyMetal::BRIEF)->map(fn (HeavyMetal $m) => $m->only(['id', 'symbol', 'name', 'parent_id']))->all(), 'check_items' => LaboratoryReports::ITEMS,
            // Names of the organization only for whoever adds people.
            'people' => $manages ? User::query()->whereIn('id', OrganizationMember::query()->select('user_id'))->orderBy('name')->get()->filter->isActive()->map->only(['id', 'name'])->values()->all() : [],
            'settings' => array_intersect_key($s, array_flip(['laboratory_warning_days', 'accreditation_warning_days', 'accreditation_recheck_days', 'laboratory_median_reports'])),
            'max_file_mb' => intdiv(config('metalindex.uploads.laboratory_max_kb'), 1024), 'virus_scanner' => VirusScan::isSetUp(), 'can' => ['create' => $access->runs(), 'catalogue' => Methods::mayCatalogue($this->user())],
        ]);
    }

    /** POST laboratories/duplicates {name, registration_number, address, except?} */
    public function duplicates(Request $request): JsonResponse
    {
        $this->laboratories()->runs() || collect($this->access()->laboratoryRoles())->contains(LaboratoryRole::Manager) || $this->requirePermission('laboratories.manage');
        $v = $request->validate(['name' => ['nullable', 'string', 'max:255'], 'registration_number' => ['nullable', 'string', 'max:100'], 'address' => ['nullable', 'string', 'max:255'], 'except' => ['nullable', 'integer']]);

        return $this->answer($this->service->similar($v, $v['except'] ?? null));
    }

    public function store(SaveLaboratoryRequest $request): JsonResponse
    {
        return ApiResponse::created($this->profile($this->service->create($this->user(), $request->validated())), 'Laboratory added as a draft.');
    }

    public function show(Laboratory $laboratory): JsonResponse
    {
        $this->laboratories();

        return $this->answer($this->profile($laboratory));
    }

    public function update(SaveLaboratoryRequest $request, Laboratory $laboratory): JsonResponse
    {
        $v = $request->validated();

        return $this->answer($this->profile($this->service->update($this->user(), $laboratory, array_diff_key($v, ['version' => 0]), (int) $v['version'])), 'Profile saved.');
    }

    /** PUT laboratories/{laboratory}/state {state, reason, version} */
    public function state(Request $request, Laboratory $laboratory): JsonResponse
    {
        $v = $request->validate(['state' => ['required', Rule::enum(LaboratoryState::class)], 'reason' => ['nullable', 'string', 'max:500'], ...self::VERSION]);

        return $this->answer($this->profile($this->service->move($this->user(), $laboratory, LaboratoryState::from($v['state']), $v['reason'] ?? null, (int) $v['version'])), 'State changed.');
    }

    public function destroy(Laboratory $laboratory): JsonResponse
    {
        $this->service->delete($this->user(), $laboratory);

        return $this->answer(null, 'Draft deleted.');
    }

    /** GET laboratories/{laboratory}/history: every change of a state in it */
    public function history(Laboratory $laboratory): JsonResponse
    {
        $this->inside($laboratory->id);
        $page = LaboratoryStateChange::query()->where('laboratory_id', $laboratory->id)->where('subject_type', $laboratory->getMorphClass())->where('subject_id', $laboratory->id)->with('user:id,name')->orderByDesc('id')->paginate(25);

        return $this->answer($page->getCollection()->map(fn (LaboratoryStateChange $c) => self::change($c, LaboratoryState::class))->all(), meta: self::page($page));
    }

    /** @param  class-string<\BackedEnum>  $states  @return array<string, mixed> */
    public static function change(LaboratoryStateChange $c, string $states): array
    {
        return ['id' => $c->id, 'from' => $c->from_state === null ? null : $states::tryFrom($c->from_state)?->label(), 'to' => $states::tryFrom($c->to_state)?->label(), 'reason' => $c->reason, 'by' => $c->user?->name, 'at' => $c->created_at->toIso8601String()];
    }

    public function logo(Laboratory $laboratory): Response
    {
        $this->laboratories();
        $laboratory->logo_path !== null || abort(404);

        return TenantFiles::picture($laboratory->logo_path);
    }

    public function saveLogo(Request $request, Laboratory $laboratory): JsonResponse
    {
        $request->validate(['logo' => ['required', 'file', 'mimes:jpg,jpeg,png', 'extensions:jpg,jpeg,png', 'max:5120']]);
        $this->service->logo($this->user(), $laboratory, $request->file('logo'));

        return $this->answer($this->profile($laboratory->refresh()), 'Logo saved.');
    }

    public function removeLogo(Laboratory $laboratory): JsonResponse
    {
        $this->service->logo($this->user(), $laboratory, null);

        return $this->answer($this->profile($laboratory->refresh()), 'Logo removed.');
    }

    public function dashboard(Laboratory $laboratory, LaboratoryDashboard $dashboard): JsonResponse
    {
        $this->inside($laboratory->id);

        return $this->answer($dashboard->of($this->user(), $laboratory));
    }

    /** GET capabilities and GET laboratories/{laboratory}/capabilities ?metal_id=&sample_type=&date= */
    public function capabilities(Request $request, Capabilities $capabilities, ?Laboratory $laboratory = null): JsonResponse
    {
        $this->laboratories();
        $v = $request->validate(['metal_id' => ['required', 'integer', MetalChoice::any()], 'sample_type' => ['required', Rule::in(array_column(SampleType::OFFERED, 'value'))], 'date' => ['nullable', 'date_format:Y-m-d']]);

        return $this->answer($capabilities->of($this->user(), (int) $v['metal_id'], $v['sample_type'], $v['date'] ?? null, $laboratory?->id));
    }

    /** @return array<string, mixed> */
    private function profile(Laboratory $l): array
    {
        $this->access(fresh: true);
        $l->loadCount(['openMembers', 'instruments', 'methods']);
        $data = (new LaboratoryResource($l))->resolve(request());

        return [...$data, 'readiness' => $data['can']['inside'] ? $this->service->readiness($l) : null];
    }
}

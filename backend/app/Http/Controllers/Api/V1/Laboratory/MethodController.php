<?php

namespace App\Http\Controllers\Api\V1\Laboratory;

use App\Http\Requests\Laboratory\SaveAnalyticalMethodRequest;
use App\Http\Requests\Laboratory\SaveLaboratoryMethodRequest;
use App\Http\Requests\Laboratory\SavePerformanceRequest;
use App\Http\Resources\Laboratory\AnalyticalMethodResource;
use App\Http\Resources\Laboratory\LaboratoryMethodResource;
use App\Http\Responses\ApiResponse;
use App\Models\AnalyticalMethod;
use App\Models\Laboratory;
use App\Models\LaboratoryMethod;
use App\Models\LaboratoryMethodVersion;
use App\Models\SampleContainer;
use App\Services\Access\ActivityLogger;
use App\Services\Custody\CustodyAccess;
use App\Services\Laboratory\AnalysisSetup;
use App\Services\Laboratory\LaboratoryAccess;
use App\Services\Laboratory\LaboratoryFiles;
use App\Services\Laboratory\Methods;
use App\Support\CommonRules;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/** The catalogue of published methods, and the versions that each laboratory works with. */
class MethodController extends LaboratoryPages
{
    public function __construct(ActivityLogger $activity, private readonly Methods $methods, private readonly LaboratoryFiles $files)
    {
        parent::__construct($activity);
    }

    /** GET analytical-methods?search=&metal_id=&status= */
    public function catalogue(Request $request): JsonResponse
    {
        $this->laboratories();
        $f = $request->validate(['search' => ['nullable', 'string', 'max:100'], 'metal_id' => ['nullable', 'integer'], 'status' => ['nullable', 'string', 'max:20'], 'page' => ['nullable', 'integer', 'min:1'], 'per_page' => ['nullable', ...CommonRules::perPage()]]);
        $page = AnalyticalMethod::query()->with(AnalyticalMethodResource::RELATIONS)->when($f['metal_id'] ?? null, fn ($q, $id) => $q->whereHas('analytes', fn ($a) => $a->where('heavy_metal_id', $id)))->when($f['status'] ?? null, fn ($q, $v) => $q->where('status', $v))
            ->when($f['search'] ?? null, fn ($q, $text) => $q->where(fn ($any) => $any->whereLike('method_code', "%{$text}%")->orWhereLike('name', "%{$text}%")->orWhereLike('technique', "%{$text}%")))->orderBy('method_code')->orderBy('id')->paginate((int) ($f['per_page'] ?? 50));

        return $this->answer(AnalyticalMethodResource::collection($page)->resolve(), meta: [...self::page($page), 'can_create' => Methods::mayCatalogue($this->user())]);
    }

    public function showPublished(AnalyticalMethod $method): JsonResponse
    {
        $this->laboratories();

        return $this->answer($this->published($method));
    }

    public function storePublished(SaveAnalyticalMethodRequest $request): JsonResponse
    {
        return ApiResponse::created($this->published($this->methods->catalogue($this->user(), null, self::columns($request->validated()))), 'Method added to the catalogue.');
    }

    public function updatePublished(SaveAnalyticalMethodRequest $request, AnalyticalMethod $method): JsonResponse
    {
        $v = $request->validated();

        return $this->answer($this->published($this->methods->catalogue($this->user(), $method, self::columns(array_diff_key($v, ['version' => 0])), (int) $v['version'])), 'Saved.');
    }

    /** "revision" is the one of the document; "version" counts the changes here. @param  array<string, mixed>  $v  @return array<string, mixed> */
    private static function columns(array $v): array
    {
        if (isset($v['revision'])) {
            $v['version'] = $v['revision'];
        }
        unset($v['revision']);

        return $v;
    }

    /** @return array<string, mixed> */
    private function published(AnalyticalMethod $m): array
    {
        return (new AnalyticalMethodResource($m->load(AnalyticalMethodResource::RELATIONS)))->resolve(request());
    }

    /** GET laboratories/{laboratory}/methods */
    public function index(Request $request, Laboratory $laboratory): JsonResponse
    {
        $inside = $this->laboratories()->inside($laboratory->id);
        $rows = LaboratoryMethodResource::load($laboratory->methods())->when(! $inside, fn ($q) => $q->whereHas('approved'))->orderBy('code')->limit(500)->get();

        return $this->answer(LaboratoryMethodResource::collection($rows)->resolve($request));
    }

    public function store(SaveLaboratoryMethodRequest $request, Laboratory $laboratory): JsonResponse
    {
        $v = $request->values();

        return ApiResponse::created($this->one($this->methods->create($this->user(), $laboratory, $v, $v['request_key'])), 'Method added as a draft.');
    }

    public function show(LaboratoryMethod $laboratoryMethod): JsonResponse
    {
        $this->laboratories();

        return $this->answer($this->one($laboratoryMethod));
    }

    /** POST laboratory-methods/{method}/versions {reason} */
    public function next(Request $request, LaboratoryMethod $laboratoryMethod): JsonResponse
    {
        $v = $request->validate([...self::KEY, ...self::REASON]);
        $this->methods->next($this->user(), $laboratoryMethod, $v['reason'], $v['request_key']);

        return ApiResponse::created($this->one($laboratoryMethod), 'New version started.');
    }

    public function update(SaveLaboratoryMethodRequest $request, LaboratoryMethodVersion $version): JsonResponse
    {
        $v = $request->values();

        return $this->after($this->methods->update($this->user(), $version, $v, (int) $v['version']), 'Saved.');
    }

    public function performance(SavePerformanceRequest $request, LaboratoryMethodVersion $version): JsonResponse
    {
        $v = $request->validated();

        return $this->after($this->methods->performance($this->user(), $version, $v['rows'], (int) $v['version']), 'Saved.');
    }

    public function submit(Request $request, LaboratoryMethodVersion $version): JsonResponse
    {
        return $this->after($this->methods->submit($this->user(), $version, (int) $request->validate(self::VERSION)['version']), 'Sent for a review.');
    }

    public function approve(Request $request, LaboratoryMethodVersion $version): JsonResponse
    {
        return $this->after($this->methods->approve($this->user(), $version, (int) $request->validate(self::VERSION)['version']), 'Approved.');
    }

    public function sendBack(Request $request, LaboratoryMethodVersion $version): JsonResponse
    {
        $v = $request->validate([...self::VERSION, ...self::REASON]);

        return $this->after($this->methods->sendBack($this->user(), $version, $v['reason'], (int) $v['version']), 'Sent back.');
    }

    private function after(LaboratoryMethodVersion $v, string $message): JsonResponse
    {
        return $this->answer($this->one(LaboratoryMethod::query()->findOrFail($v->laboratory_method_id)), $message);
    }

    /** @return array<string, mixed> */
    private function one(LaboratoryMethod $m): array
    {
        $m = LaboratoryMethodResource::load(LaboratoryMethod::query())->findOrFail($m->id);
        $files = $this->files->listed($this->user(), $m->versions);
        $data = (new LaboratoryMethodResource($m))->resolve(request());
        $data['versions'] = array_map(fn (array $v) => [...$v, 'files' => $files[$v['id']] ?? []], $data['versions']);

        return $data;
    }

    /** GET containers/{container}/analysis-options?metal_ids[]=: the approved methods and the instruments to choose from */
    public function options(Request $request, SampleContainer $container, AnalysisSetup $setup): JsonResponse
    {
        $laboratory = $container->laboratory_id;
        $laboratory !== null && CustodyAccess::of($this->access())->inLaboratory($laboratory) || LaboratoryAccess::refuse('Only the people of the laboratory that has it can analyse it.');
        $metals = array_map(intval(...), $request->validate(['metal_ids' => ['sometimes', 'array', 'max:100'], 'metal_ids.*' => ['integer']])['metal_ids'] ?? []);

        return $this->answer($setup->options($this->user(), $container->laboratory()->firstOrFail(), $container->sample->sample_type->value, $metals));
    }
}

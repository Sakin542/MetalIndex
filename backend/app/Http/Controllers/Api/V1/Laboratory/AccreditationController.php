<?php

namespace App\Http\Controllers\Api\V1\Laboratory;

use App\Http\Requests\Laboratory\SaveAccreditationRequest;
use App\Http\Requests\Laboratory\SaveScopeLineRequest;
use App\Http\Resources\Laboratory\AccreditationResource;
use App\Http\Responses\ApiResponse;
use App\Models\Accreditation;
use App\Models\AccreditationBody;
use App\Models\AccreditationCheck;
use App\Models\Laboratory;
use App\Services\Access\ActivityLogger;
use App\Services\Laboratory\Accreditations;
use App\Services\Laboratory\LaboratoryFiles;
use App\Services\Laboratory\Methods;
use App\Support\CommonRules;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

/** What certificates say, and what people found on the official pages. Nothing is looked up by MetalIndex. */
class AccreditationController extends LaboratoryPages
{
    public function __construct(ActivityLogger $activity, private readonly Accreditations $accreditations, private readonly LaboratoryFiles $files)
    {
        parent::__construct($activity);
    }

    public function bodies(): JsonResponse
    {
        $this->laboratories();

        return $this->answer(AccreditationBody::query()->with('checker:id,name')->orderBy('name')->get()->map(AccreditationResource::body(...))->all(), meta: ['can_create' => Methods::mayCatalogue($this->user())]);
    }

    /** POST accreditation-bodies and PUT accreditation-bodies/{body} */
    public function saveBody(Request $request, ?AccreditationBody $body = null): JsonResponse
    {
        $new = $body?->exists !== true;
        $v = $request->validate([
            'name' => ['required', 'string', 'max:255'], 'short_name' => ['nullable', 'string', 'max:40'], 'country' => ['nullable', ...CommonRules::countryCode()], 'source_name' => ['nullable', 'string', 'max:255'], 'source_url' => ['nullable', 'url:https,http', 'max:500'],
            'checked' => ['sometimes', 'boolean'], ...($new ? [] : self::VERSION),
        ]);
        $saved = $this->accreditations->body($this->user(), $new ? null : $body, array_diff_key($v, ['version' => 0]), $new ? null : (int) $v['version']);
        $data = AccreditationResource::body($saved->refresh()->load('checker:id,name'));

        return $new ? ApiResponse::created($data, 'Accreditation body added.') : $this->answer($data, 'Saved.');
    }

    /** GET laboratories/{laboratory}/accreditations */
    public function index(Laboratory $laboratory): JsonResponse
    {
        $this->laboratories();
        $rows = $laboratory->accreditations()->with(AccreditationResource::RELATIONS)->orderByDesc('expires_on')->orderByDesc('id')->limit(100)->get();

        return $this->answer($this->all($rows), meta: ['today' => $laboratory->today(), 'zone' => $laboratory->zone()]);
    }

    public function store(SaveAccreditationRequest $request, Laboratory $laboratory): JsonResponse
    {
        $v = $request->validated();

        return ApiResponse::created($this->one($this->accreditations->create($this->user(), $laboratory, array_diff_key($v, ['request_key' => 0]), $v['request_key'])), 'Certificate added.');
    }

    public function update(SaveAccreditationRequest $request, Accreditation $accreditation): JsonResponse
    {
        $v = $request->validated();

        return $this->answer($this->one($this->accreditations->update($this->user(), $accreditation, array_diff_key($v, ['version' => 0]), (int) $v['version'])), 'Saved.');
    }

    public function addLine(SaveScopeLineRequest $request, Accreditation $accreditation): JsonResponse
    {
        $this->accreditations->addLine($this->user(), $accreditation, $request->validated());

        return ApiResponse::created($this->one($accreditation), 'Line added.');
    }

    /** POST accreditations/{accreditation}/scope-lines/{line}/end {until_on} */
    public function endLine(Request $request, Accreditation $accreditation, int $line): JsonResponse
    {
        $this->accreditations->endLine($this->user(), $accreditation, $line, $request->validate(['until_on' => ['required', 'date_format:Y-m-d']])['until_on']);

        return $this->answer($this->one($accreditation), 'The line ends on that day.');
    }

    /** POST accreditations/{accreditation}/checks: what a person saw on the official page */
    public function check(Request $request, Accreditation $accreditation): JsonResponse
    {
        $v = $request->validate([...self::KEY, 'checked_on' => ['required', 'date_format:Y-m-d'], 'result' => ['required', Rule::in(AccreditationCheck::RESULTS)], 'effective_on' => ['nullable', 'date_format:Y-m-d'], 'url' => ['required', 'url:https,http', 'max:500'], 'note' => ['nullable', 'string', 'max:1000']]);
        $check = $this->accreditations->check($this->user(), $accreditation, array_diff_key($v, ['request_key' => 0]), $v['request_key']);

        return ApiResponse::created([...$this->one($accreditation), 'check_id' => $check->id], 'Check written down.');
    }

    /** @return array<string, mixed> */
    private function one(Accreditation $a): array
    {
        return $this->all([$a->refresh()->load(AccreditationResource::RELATIONS)])[0];
    }

    /** @param  iterable<Accreditation>  $rows  @return list<array<string, mixed>> */
    private function all(iterable $rows): array
    {
        $rows = collect($rows);
        $files = $this->files->listed($this->user(), $rows);
        $ofChecks = $this->files->listed($this->user(), $rows->flatMap(fn (Accreditation $a) => $a->checks->each->setRelation('accreditation', $a)));

        return $rows->map(function (Accreditation $a) use ($files, $ofChecks) {
            $data = (new AccreditationResource($a))->resolve(request());
            $data['checks'] = array_map(fn (array $c) => [...$c, 'files' => $ofChecks[$c['id']] ?? []], $data['checks']);

            return [...$data, 'files' => $files[$a->id] ?? []];
        })->values()->all();
    }
}

<?php

namespace App\Http\Controllers\Api\V1\Laboratory;

use App\Http\Requests\Laboratory\SaveAuthorizationRequest;
use App\Http\Requests\Laboratory\SaveLaboratoryPersonRequest;
use App\Http\Resources\Laboratory\AuthorizationResource;
use App\Http\Resources\Laboratory\LaboratoryPersonResource;
use App\Http\Responses\ApiResponse;
use App\Models\Laboratory;
use App\Models\LaboratoryAuthorization;
use App\Models\LaboratoryMember;
use App\Services\Access\ActivityLogger;
use App\Services\Laboratory\LaboratoryFiles;
use App\Services\Laboratory\People;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/** Who works in a laboratory, and for which methods each person is authorized. */
class LaboratoryPeopleController extends LaboratoryPages
{
    public function __construct(ActivityLogger $activity, private readonly People $people, private readonly LaboratoryFiles $files)
    {
        parent::__construct($activity);
    }

    /** GET laboratories/{laboratory}/people?ended=1 */
    public function index(Request $request, Laboratory $laboratory): JsonResponse
    {
        $access = $this->laboratories();
        $ended = $request->boolean('ended') && $access->inside($laboratory->id);
        $people = $laboratory->members()->when(! $ended, fn ($q) => $q->whereNull('ended_at'))->with(['user:id,name', 'laboratory'])->get()->sortBy([fn ($a, $b) => ($a->ended_at !== null) <=> ($b->ended_at !== null), fn ($a, $b) => strcasecmp($a->personName(), $b->personName())])->values();
        $files = $this->files->listed($this->user(), $people);

        return $this->answer($people->map(fn (LaboratoryMember $m) => [...(new LaboratoryPersonResource($m))->resolve($request), 'files' => $files[$m->id] ?? []])->all());
    }

    public function store(SaveLaboratoryPersonRequest $request, Laboratory $laboratory): JsonResponse
    {
        return ApiResponse::created($this->person($this->people->add($this->user(), $laboratory, $request->validated())), 'Person added.');
    }

    /** PUT laboratory-people/{member} */
    public function update(SaveLaboratoryPersonRequest $request, LaboratoryMember $member): JsonResponse
    {
        $v = $request->validated();

        return $this->answer($this->person($this->people->update($this->user(), $member, array_diff_key($v, ['version' => 0]), (int) $v['version'])), 'Saved.');
    }

    /** POST laboratory-people/{member}/end {reason} */
    public function end(Request $request, LaboratoryMember $member): JsonResponse
    {
        $this->people->end($this->user(), $member, $request->validate(self::REASON)['reason']);

        return $this->answer(null, 'The membership has ended.');
    }

    /** GET laboratories/{laboratory}/authorizations?ended=1 */
    public function authorizations(Request $request, Laboratory $laboratory): JsonResponse
    {
        $this->inside($laboratory->id);
        $rows = LaboratoryAuthorization::query()->where('laboratory_id', $laboratory->id)->when(! $request->boolean('ended'), fn ($q) => $q->whereNull('ended_at'))->with(AuthorizationResource::RELATIONS)->orderByDesc('id')->limit(500)->get();
        $files = $this->files->listed($this->user(), $rows);

        return $this->answer($rows->map(fn (LaboratoryAuthorization $a) => [...(new AuthorizationResource($a))->resolve($request), 'files' => $files[$a->id] ?? []])->all());
    }

    public function authorizeWork(SaveAuthorizationRequest $request, Laboratory $laboratory): JsonResponse
    {
        $v = $request->validated();

        return ApiResponse::created($this->authorization($this->people->authorize($this->user(), $laboratory, array_diff_key($v, ['request_key' => 0]), $v['request_key'])), 'Authorization given.');
    }

    /** POST laboratory-authorizations/{authorization}/end {reason} */
    public function endAuthorization(Request $request, LaboratoryAuthorization $authorization): JsonResponse
    {
        $this->inside($authorization->laboratory_id);

        return $this->answer($this->authorization($this->people->endAuthorization($this->user(), $authorization, $request->validate(self::REASON)['reason'])), 'The authorization has ended.');
    }

    /** @return array<string, mixed> */
    private function person(LaboratoryMember $m): array
    {
        return (new LaboratoryPersonResource($m->load(['user:id,name', 'laboratory'])))->resolve(request());
    }

    /** @return array<string, mixed> */
    private function authorization(LaboratoryAuthorization $a): array
    {
        return (new AuthorizationResource($a->load(AuthorizationResource::RELATIONS)))->resolve(request());
    }
}

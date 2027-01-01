<?php

namespace App\Http\Controllers\Api\V1\Custody;

use App\Models\Laboratory;
use App\Models\OrganizationMember;
use App\Models\User;
use App\Services\Access\ActivityLogger;
use App\Services\Custody\CustodyAccess;
use App\Services\Custody\LaboratoryTeam;
use App\Services\Custody\Receipts;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/** The people of each laboratory and how it receives samples. Its address and contact: the laboratories module. */
class LaboratoryTeamController extends CustodyPages
{
    public function __construct(ActivityLogger $activity, private readonly LaboratoryTeam $team)
    {
        parent::__construct($activity);
    }

    /** GET custody-laboratories */
    public function index(Receipts $receipts): JsonResponse
    {
        $this->requireView('laboratories.view');
        $access = CustodyAccess::of($this->access());
        $names = LaboratoryTeam::names($access);
        $people = $names ? User::query()->whereIn('id', OrganizationMember::query()->select('user_id'))->orderBy('name')->get()->filter(fn (User $u) => $u->isActive() && CustodyAccess::for($u)->access->may('samples.review')) : collect();

        return $this->answer(Laboratory::query()->visibleTo($this->user())->with('openMembers.user:id,name')->orderBy('name')->get()->map(function (Laboratory $l) use ($access, $names, $receipts) {
            [$min, $max] = $receipts->range($l);

            return [
                ...$l->only(['id', 'name', 'laboratory_code', 'accreditation_number', 'accreditation_body', 'email', 'phone', 'address', 'city', 'country', 'sample_number_format']), 'status' => $l->status->value,
                'temperature_min' => $l->temperature_min === null ? null : (float) $l->temperature_min, 'temperature_max' => $l->temperature_max === null ? null : (float) $l->temperature_max, 'range' => Receipts::words($min, $max),
                'members' => $l->openMembers->map(fn ($m) => $m->user->only(['id', 'name']))->sortBy('name')->values()->all(),
                'can' => ['board' => $access->access->seesAll() || in_array($l->id, $access->access->laboratoryIds(), true), 'members' => $names, 'settings' => LaboratoryTeam::setsUp($access, $l)],
            ];
        })->all(), meta: ['people' => $people->map->only(['id', 'name'])->values()->all()]);
    }

    public function add(Request $request, Laboratory $laboratory, Receipts $receipts): JsonResponse
    {
        $this->team->add($this->user(), $laboratory, (int) $request->validate(['user_id' => ['required', 'integer']])['user_id']);

        return $this->index($receipts);
    }

    public function remove(Laboratory $laboratory, int $person, Receipts $receipts): JsonResponse
    {
        $this->team->remove($this->user(), $laboratory, $person);

        return $this->index($receipts);
    }

    /** PUT laboratories/{laboratory}/receipt-settings {temperature_min, temperature_max, sample_number_format} */
    public function settings(Request $request, Laboratory $laboratory, Receipts $receipts): JsonResponse
    {
        $this->team->settings($this->user(), $laboratory, $request->validate([
            'temperature_min' => ['present', 'nullable', 'numeric', 'between:-100,100'], 'temperature_max' => ['present', 'nullable', 'numeric', 'between:-100,100', ...($request->filled('temperature_min') ? ['gte:temperature_min'] : [])],
            'sample_number_format' => ['present', 'nullable', 'string', 'max:40', 'regex:/^[A-Za-z0-9\/._-]*(\{year\})?[A-Za-z0-9\/._-]*\{number\}[A-Za-z0-9\/._-]*$/'],
        ], ['sample_number_format.regex' => 'The format needs {number}, for example LAB-{year}-{number}.', 'temperature_max.gte' => 'The highest temperature is below the lowest one.']));

        return $this->index($receipts);
    }
}

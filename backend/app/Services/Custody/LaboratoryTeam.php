<?php

namespace App\Services\Custody;

use App\Models\Laboratory;
use App\Models\LaboratoryMember;
use App\Models\OrganizationMember;
use App\Models\User;
use App\Services\Access\ActivityLogger;
use App\Services\Tracking\TrackingLive;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/** Who works in a laboratory, and how it receives samples. */
class LaboratoryTeam
{
    public function __construct(private readonly ActivityLogger $activity, private readonly TrackingLive $live) {}

    /** Only who runs the organization: otherwise an analyst could open every laboratory for themselves. */
    public static function names(CustodyAccess $access): bool
    {
        return $access->access->runsOrganization() && $access->access->organization->allowUnlessReadOnly()->allowed() && $access->access->may('laboratories.manage');
    }

    public static function setsUp(CustodyAccess $access, Laboratory $laboratory): bool
    {
        return $access->access->may('laboratories.manage') && $access->inLaboratory($laboratory->id);
    }

    public function add(User $actor, Laboratory $laboratory, int $person): void
    {
        self::names(CustodyAccess::for($actor)) || CustodyAccess::refuse('Only an owner or admin of the organization can choose the people of a laboratory.');
        $user = User::query()->whereKey($person)->whereIn('id', OrganizationMember::query()->select('user_id'))->first();
        $user !== null && $user->isActive() && CustodyAccess::for($user)->access->may('samples.review') || throw ValidationException::withMessages(['user_id' => ['Choose an active person whose role receives samples.']]);
        DB::transaction(function () use ($actor, $laboratory, $user) {
            $member = LaboratoryMember::query()->firstOrCreate(['laboratory_id' => $laboratory->id, 'user_id' => $user->id], ['added_by' => $actor->id]);
            $member->wasRecentlyCreated && $this->said($laboratory, 'laboratory_member_added', "Added {$user->name} to {$laboratory->name}");
        });
    }

    public function remove(User $actor, Laboratory $laboratory, int $person): void
    {
        self::names(CustodyAccess::for($actor)) || CustodyAccess::refuse('Only an owner or admin of the organization can choose the people of a laboratory.');
        DB::transaction(function () use ($laboratory, $person) {
            $member = LaboratoryMember::query()->with('user:id,name')->where('laboratory_id', $laboratory->id)->where('user_id', $person)->firstOrFail();
            $member->delete();
            $this->said($laboratory, 'laboratory_member_removed', "Removed {$member->user->name} from {$laboratory->name}");
        });
    }

    /** @param  array<string, mixed>  $values  temperature_min, temperature_max, sample_number_format */
    public function settings(User $actor, Laboratory $laboratory, array $values): void
    {
        self::setsUp(CustodyAccess::for($actor), $laboratory) || CustodyAccess::refuse('Only people of this laboratory can change how it receives samples.');
        DB::transaction(function () use ($laboratory, $values) {
            $old = $laboratory->only(array_keys($values));
            $laboratory->fill($values)->save();
            $this->said($laboratory, 'laboratory_receipt_changed', "Changed how {$laboratory->name} receives samples", $old, $values);
        });
    }

    /** @param  array<string, mixed>|null  $old  @param  array<string, mixed>|null  $new */
    private function said(Laboratory $laboratory, string $action, string $text, ?array $old = null, ?array $new = null): void
    {
        $this->activity->log('samples', $action, $text, $laboratory, $old, $new);
        $this->live->note(null, 'laboratory', $laboratory->id, TrackingLive::now());
    }
}

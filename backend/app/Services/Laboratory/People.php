<?php

namespace App\Services\Laboratory;

use App\Enums\LaboratoryRole;
use App\Exceptions\ApiException;
use App\Models\Laboratory;
use App\Models\LaboratoryAuthorization;
use App\Models\LaboratoryMember;
use App\Models\LaboratoryMethod;
use App\Models\OrganizationMember;
use App\Models\User;
use App\Services\Tracking\TrackingLive;
use Illuminate\Validation\ValidationException;

/** Who works in a laboratory, and who may do what there. Nothing here makes an account or a password. */
class People
{
    public function __construct(private readonly LaboratoryWork $work, private readonly TrackingLive $tracking) {}

    /** @param  array<string, mixed>  $values  user_id, or only a name for somebody without an account */
    public function add(User $actor, Laboratory $laboratory, array $values): LaboratoryMember
    {
        return $this->work->in($laboratory->id, function (Laboratory $l) use ($actor, $values) {
            $role = LaboratoryRole::from($values['role']);
            $this->mayName($actor, $l, $role);
            if (($values['user_id'] ?? null) !== null) {
                unset($values['name']);
                $user = User::query()->whereKey($values['user_id'])->whereIn('id', OrganizationMember::query()->select('user_id'))->first();
                $user !== null && $user->isActive() || throw ValidationException::withMessages(['user_id' => ['Choose an active person of this organization.']]);
                $before = LaboratoryMember::query()->where('laboratory_id', $l->id)->where('open_user_id', $user->id)->first();
                if ($before !== null) {
                    return $before; // sent twice, or added by somebody else just now
                }
            } elseif ($role !== LaboratoryRole::Analyst && $role !== LaboratoryRole::ReadOnly) {
                throw ValidationException::withMessages(['role' => ['A person without an account cannot approve or manage anything.']]);
            }
            $m = LaboratoryMember::query()->create([...$values, 'laboratory_id' => $l->id, 'added_by' => $actor->id])->refresh();
            $this->said($l, $m, 'laboratory_member_added', "Added {$m->personName()} to {$l->name}", 'added', null, ['role' => $role->value]);

            return $m;
        });
    }

    /** @param  array<string, mixed>  $values */
    public function update(User $actor, LaboratoryMember $member, array $values, int $version): LaboratoryMember
    {
        return $this->work->in($member->laboratory_id, function (Laboratory $l) use ($actor, $member, $values, $version) {
            $m = LaboratoryMember::query()->lockForUpdate()->findOrFail($member->id);
            $this->mayName($actor, $l, $m->role);
            $m->requireVersion($version);
            $m->ended_at === null || throw ApiException::conflict('This membership has ended. Add the person again.');
            if (isset($values['role'])) {
                $this->mayName($actor, $l, $role = LaboratoryRole::from($values['role']));
                $m->user_id !== null || in_array($role, [LaboratoryRole::Analyst, LaboratoryRole::ReadOnly], true) || throw ValidationException::withMessages(['role' => ['A person without an account cannot approve or manage anything.']]);
            }
            $m->user_id === null || $values = array_diff_key($values, ['name' => 0]);
            $this->work->save($m, $values, 'laboratory_member_changed', "Changed the membership of {$m->personName()} in {$l->name}") && $this->note($l, $m, 'updated');

            return $m;
        });
    }

    public function end(User $actor, LaboratoryMember $member, string $reason): LaboratoryMember
    {
        return $this->work->in($member->laboratory_id, function (Laboratory $l) use ($actor, $member, $reason) {
            $m = LaboratoryMember::query()->lockForUpdate()->findOrFail($member->id);
            $this->mayName($actor, $l, $m->role);

            return $this->close($l, $m, $actor, $reason);
        });
    }

    /** Also for the job, when the last day is over. */
    public function close(Laboratory $l, LaboratoryMember $m, ?User $actor, string $reason): LaboratoryMember
    {
        if ($m->ended_at !== null) {
            return $m;
        }
        $m->fill(['ended_at' => now(), 'ended_by' => $actor?->id, 'end_reason' => $reason, 'open_user_id' => null])->save();
        $this->said($l, $m, 'laboratory_member_removed', "Ended the membership of {$m->personName()} in {$l->name}", 'ended', reason: $reason);

        return $m;
    }

    /** Managers are named by the organization, otherwise one could open the laboratory for anybody. */
    private function mayName(User $actor, Laboratory $l, LaboratoryRole $role): void
    {
        $access = LaboratoryAccess::for($actor);
        $access->manages($l->id) || LaboratoryAccess::refuse();
        $role !== LaboratoryRole::Manager || $access->runs() || LaboratoryAccess::refuse('Only an owner or admin of the organization names the managers of a laboratory.');
    }

    /** @param  array<string, mixed>  $values */
    public function authorize(User $actor, Laboratory $laboratory, array $values, string $key): LaboratoryAuthorization
    {
        $key = LaboratoryWork::key($actor, $key);

        return $this->work->in($laboratory->id, function (Laboratory $l) use ($actor, $values, $key) {
            LaboratoryAccess::for($actor)->manages($l->id) || LaboratoryAccess::refuse();
            if (($before = LaboratoryWork::repeated(LaboratoryAuthorization::class, $key)) !== null) {
                return $before;
            }
            $m = LaboratoryMember::query()->where('laboratory_id', $l->id)->whereNull('ended_at')->find($values['laboratory_member_id']) ?? throw ValidationException::withMessages(['laboratory_member_id' => ['Choose a person of this laboratory.']]);
            $m->user_id !== $actor->id || throw new ApiException('Nobody can approve their own authorization. Another manager or an owner of the organization has to do it.', 403, errorCode: 'own_authorization');
            $method = LaboratoryMethod::query()->where('laboratory_id', $l->id)->find($values['laboratory_method_id']) ?? throw ValidationException::withMessages(['laboratory_method_id' => ['Choose a method of this laboratory.']]);
            ($values['instrument_id'] ?? null) === null || $l->instruments()->whereKey($values['instrument_id'])->exists() || throw ValidationException::withMessages(['instrument_id' => ['Choose an instrument of this laboratory.']]);
            $m->user_id !== null || array_diff($values['work'], ['prepare', 'analyse']) === [] || throw ValidationException::withMessages(['work' => ['A person without an account cannot review or authorize anything.']]);
            $a = LaboratoryAuthorization::query()->create([...$values, 'laboratory_id' => $l->id, 'approved_by' => $actor->id, 'request_key' => $key])->refresh();
            $this->work->log('laboratory_authorization_added', "Authorized {$m->personName()} for {$method->code} in {$l->name}", $a, null, ['work' => $a->work, 'sample_types' => $a->sample_types, 'valid_from' => $a->valid_from->toDateString(), 'valid_until' => $a->valid_until?->toDateString()]);
            $this->work->live->note($l->id, 'authorization', $a->id, 'added', $a->version);

            return $a;
        });
    }

    public function endAuthorization(User $actor, LaboratoryAuthorization $authorization, string $reason): LaboratoryAuthorization
    {
        return $this->work->in($authorization->laboratory_id, function (Laboratory $l) use ($actor, $authorization, $reason) {
            LaboratoryAccess::for($actor)->manages($l->id) || LaboratoryAccess::refuse();
            $a = LaboratoryAuthorization::query()->lockForUpdate()->findOrFail($authorization->id);
            if ($a->ended_at === null) {
                $a->fill(['ended_at' => now(), 'ended_by' => $actor->id, 'end_reason' => $reason])->save();
                $this->work->log('laboratory_authorization_ended', "Ended an authorization of {$a->member->personName()} in {$l->name}", $a, reason: $reason);
                $this->work->live->note($l->id, 'authorization', $a->id, 'ended', $a->version);
            }

            return $a;
        });
    }

    /** The authorization somebody has today for this work, checked now and not by a job. */
    public function authorizationFor(User $person, Laboratory $l, int $method, ?int $instrument, string $sampleType, string $work): ?LaboratoryAuthorization
    {
        return LaboratoryAuthorization::query()->where('laboratory_id', $l->id)->where('laboratory_method_id', $method)->whereNull('ended_at')
            ->whereHas('member', fn ($q) => $q->where('open_user_id', $person->id))->where(fn ($q) => $q->whereNull('instrument_id')->when($instrument !== null, fn ($any) => $any->orWhere('instrument_id', $instrument)))
            ->orderByDesc('id')->get()->first(fn (LaboratoryAuthorization $a) => $a->holdsOn($l->today()) && in_array($work, $a->work, true) && in_array($sampleType, $a->sample_types, true));
    }

    /** @param  array<string, mixed>|null  $old  @param  array<string, mixed>|null  $new */
    private function said(Laboratory $l, LaboratoryMember $m, string $action, string $text, string $type, ?array $old = null, ?array $new = null, ?string $reason = null): void
    {
        $this->work->log($action, $text, $l, $old, $new, $reason);
        $this->note($l, $m, $type);
    }

    private function note(Laboratory $l, LaboratoryMember $m, string $type): void
    {
        $this->work->live->note($l->id, 'member', $m->id, $type, $m->version);
        $this->tracking->note(null, 'laboratory', $l->id, TrackingLive::now());
    }
}

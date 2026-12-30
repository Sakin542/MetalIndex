<?php

namespace App\Services\Field;

use App\Exceptions\ApiException;
use App\Models\FieldDevice;
use App\Models\FieldSession;
use App\Models\SamplingVisit;
use App\Models\User;
use App\Services\Access\ActivityLogger;
use App\Services\Auth\SessionService;
use App\Support\DeviceName;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;

/** The phones people use in the field. A blocked one gets no data any more, and its session has ended. */
class FieldDevices
{
    public function __construct(private readonly SessionService $sessions, private readonly ActivityLogger $activity, private readonly FieldLive $live) {}

    /** The phone that is asking; 403 when it was signed out. */
    public function of(Request $request, string $uuid): FieldDevice
    {
        $user = $request->user();
        $device = FieldDevice::query()->firstOrCreate(['user_id' => $user->id, 'uuid' => $uuid], ['name' => mb_substr(DeviceName::from($request->userAgent()), 0, 100)]);
        $device->blocked_at === null || throw new ApiException('This device was signed out of field work. Log in again on another device, or ask a Project Manager.', 403, errorCode: 'device_blocked');
        $hash = $request->hasSession() ? $this->sessions->publicId($request->session()->getId()) : null;
        $device->session_hash === $hash || $device->update(['session_hash' => $hash]);

        return $device;
    }

    /** What the phone says about itself at each contact. @param  list<array{visit_id: int, waiting: int, drafts: int}>  $visits  What stays there */
    public function contact(FieldDevice $device, Carbon $sentAt, array $visits): void
    {
        $device->update(['last_sync_at' => now(), 'clock_offset_s' => max(-2_000_000_000, min(2_000_000_000, (int) round($sentAt->diffInSeconds(now(), false))))]);
        $sessions = FieldSession::query()->where('field_device_id', $device->id)->whereIn('sampling_visit_id', array_column($visits, 'visit_id'))->with('visit.plan')->get()->keyBy('sampling_visit_id');
        foreach ($visits as $row) {
            $session = $sessions[$row['visit_id']] ?? null;
            if ($session !== null) {
                $session->update(['last_sync_at' => now(), 'waiting' => $row['waiting'], 'drafts' => $row['drafts']]);
                $this->live->note($session->visit, 'phone');
            }
        }
    }

    /** The phone has the visit now. Only for this one, the work of this person is accepted later if they lose access. */
    public function prepared(FieldDevice $device, SamplingVisit $visit): FieldSession
    {
        $session = FieldSession::query()->firstOrNew(['sampling_visit_id' => $visit->id, 'field_device_id' => $device->id], ['project_id' => $visit->projectId(), 'user_id' => $device->user_id]);
        $isNew = ! $session->exists;
        $session->fill(['prepared_at' => now()])->save();
        $isNew && $this->activity->log('field', 'field_visit_downloaded', "Prepared the visit of {$visit->start_date->toDateString()} ({$visit->plan->name}) for work without a connection", $visit, null, ['device' => $device->name]);

        return $session;
    }

    /** "Sign out this device": its session ends, and it is refused when somebody logs in on it again. */
    public function block(User $actor, FieldDevice $device, bool $blocked): void
    {
        if (($device->blocked_at !== null) === $blocked) {
            return;
        }
        $device->forceFill(['blocked_at' => $blocked ? now() : null, 'blocked_by' => $blocked ? $actor->id : null])->save();
        $blocked && $device->session_hash !== null && $this->sessions->endSession($device->user, $device->session_hash);
        $this->activity->log('field', $blocked ? 'field_device_signed_out' : 'field_device_allowed', ($blocked ? 'Signed out' : 'Allowed')." the field device {$device->name} of {$device->user->name}", $device->user);
    }
}

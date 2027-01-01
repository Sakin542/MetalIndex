<?php

namespace App\Services\Laboratory;

use App\Enums\AccreditationState as AState;
use App\Enums\LaboratoryRole;
use App\Enums\LaboratoryState;
use App\Models\Instrument;
use App\Models\Laboratory;
use App\Models\LaboratoryAuthorization;
use App\Models\LaboratoryMember;
use App\Models\LaboratoryReminder;
use App\Models\User;
use App\Services\Organizations\OrganizationSettingsService;
use App\Support\Tenancy\TenantContext;
use Closure;
use Illuminate\Support\Carbon;

/**
 * Dates that come near or are over. It only tells people: whether something may be used is
 * looked at when it is used. Each thing is told once, also when this runs twice.
 */
class LaboratoryWatch
{
    public function __construct(private readonly LaboratoryWork $work, private readonly People $people, private readonly Accreditations $accreditations, private readonly OrganizationSettingsService $settings) {}

    /** @return int How many were told now */
    public function run(): int
    {
        $days = (int) $this->settings->all(TenantContext::current()->organization())['laboratory_warning_days'];

        return Laboratory::query()->whereIn('status', [LaboratoryState::Active, LaboratoryState::Suspended, LaboratoryState::Draft])->orderBy('id')->get()
            // One laboratory with a problem does not stop the others.
            ->sum(fn (Laboratory $l) => rescue(fn () => $this->look($l, $l->today(), Carbon::parse($l->today())->addDays($days)->toDateString()), 0));
    }

    private function look(Laboratory $l, string $today, string $soon): int
    {
        $n = 0;
        foreach ($l->members()->whereNull('ended_at')->whereNotNull('ends_on')->whereDate('ends_on', '<', $today)->pluck('id') as $id) {
            $this->work->in($l->id, function (Laboratory $locked) use ($id, $today) {
                $m = LaboratoryMember::query()->lockForUpdate()->with('user')->find($id);
                $m !== null && $m->ended_at === null && $m->ends_on !== null && $m->ends_on->toDateString() < $today && $this->people->close($locked, $m, null, 'The last day is over.');
            });
        }
        foreach (LaboratoryAuthorization::query()->where('laboratory_id', $l->id)->whereNull('ended_at')->whereNotNull('valid_until')->whereDate('valid_until', '<=', $soon)->whereHas('member', fn ($q) => $q->whereNull('ended_at'))->with(['member.user', 'method'])->get() as $a) {
            [$day, $over] = [$a->valid_until->toDateString(), $a->valid_until->toDateString() < $today];
            $n += $this->once($l, "authorization:{$a->id}:{$day}:".($over ? 'ended' : 'soon'), fn () => $this->tell($l, $over ? "An authorization of {$a->member->personName()} has ended" : "An authorization of {$a->member->personName()} ends on {$day}", "{$l->name}: {$a->method->code}".($over ? '. It allows no new work.' : ''), "/dashboard/laboratories/{$l->id}?tab=analysts", 'authorization', $a->id, $a->member->open_user_id === null ? null : $a->member->user));
        }
        foreach ($l->instruments()->where('operational_status', '!=', 'retired')->with('responsible')->get() as $i) {
            foreach (['calibration' => $i->next_calibration_date, 'maintenance' => $i->next_maintenance_date] as $what => $date) {
                $day = $date?->toDateString();
                if ($day === null || $day > $soon) {
                    continue;
                }
                $late = $day < $today;
                $n += $this->once($l, "{$what}:{$i->id}:{$day}:".($late ? 'late' : 'soon'), fn () => $this->tell($l, "The {$what} of {$i->name} ".($late ? "is late since {$day}" : "is due on {$day}"), "{$l->name}: {$i->instrument_code}".($late && $what === 'calibration' ? '. It cannot be used until it is calibrated, or a manager allows one use.' : ''), "/dashboard/laboratories/instruments/{$i->id}", 'instrument', $i->id, $i->responsible));
            }
        }
        foreach ($this->accreditations->of([$l->id])->get($l->id, collect()) as $a) {
            $state = $this->accreditations->state($a, $today);
            $link = "/dashboard/laboratories/{$l->id}?tab=accreditation";
            $day = $a->expires_on?->toDateString();
            if (in_array($state, [AState::EndsSoon, AState::Expired], true)) {
                $n += $this->once($l, "accreditation:{$a->id}:{$day}:{$state->value}", fn () => $this->tell($l, "The certificate {$a->certificate_number} ".($state === AState::Expired ? "expired on {$day}" : "ends on {$day}"), "{$l->name}: {$a->body->name}", $link, 'accreditation', $a->id));
            }
            $again = $this->accreditations->recheckOn($a);
            if ($again !== null && $again <= $today && ! in_array($state, [AState::Expired, AState::Withdrawn], true)) {
                $n += $this->once($l, "recheck:{$a->id}:{$again}", fn () => $this->tell($l, "Check the certificate {$a->certificate_number} again", "{$l->name}: open the page of {$a->body->name} and write down what it says.", $link, 'accreditation', $a->id));
            }
        }

        return $n;
    }

    private function once(Laboratory $l, string $key, Closure $tell): int
    {
        // Mostly told already: then nothing is locked.
        if (LaboratoryReminder::query()->where('reminder_key', $key)->exists()) {
            return 0;
        }

        return $this->work->in($l->id, function () use ($l, $key, $tell) {
            if (LaboratoryReminder::query()->where('reminder_key', $key)->exists()) {
                return 0;
            }
            LaboratoryReminder::query()->create(['laboratory_id' => $l->id, 'reminder_key' => $key]);
            $tell();

            return 1;
        });
    }

    private function tell(Laboratory $l, string $title, string $text, string $path, string $kind, int $id, ?User $also = null): void
    {
        $quality = $kind === 'accreditation' ? $l->openMembers()->where('role', LaboratoryRole::Quality)->with(['user', 'laboratory'])->get()->filter->isCurrent()->map->user : [];
        $this->work->tell($this->work->managers($l)->concat($quality)->concat($also === null || ! $also->isActive() ? [] : [$also]), 'laboratory_due', $title, $text, $path);
        $this->work->live->note($l->id, $kind, $id, 'due');
    }
}

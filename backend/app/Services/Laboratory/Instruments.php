<?php

namespace App\Services\Laboratory;

use App\Enums\InstrumentLogKind as Kind;
use App\Enums\InstrumentStatus as State;
use App\Exceptions\ApiException;
use App\Models\AnalysisUse;
use App\Models\CalibrationPermit;
use App\Models\Instrument;
use App\Models\InstrumentCalibration;
use App\Models\InstrumentLog;
use App\Models\Laboratory;
use App\Models\TrackingCode;
use App\Models\User;
use App\Services\Tracking\TrackingCodes;
use Closure;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Carbon;
use Illuminate\Validation\ValidationException;

/** Instruments, their state, calibration and logbook. All of it is what people write down; no instrument is connected. */
class Instruments
{
    public function __construct(private readonly LaboratoryWork $work, private readonly TrackingCodes $codes) {}

    /** @param  array<string, mixed>  $values */
    public function create(User $actor, Laboratory $laboratory, array $values): Instrument
    {
        return $this->work->in($laboratory->id, function (Laboratory $l) use ($actor, $values) {
            LaboratoryAccess::for($actor)->manages($l->id) || LaboratoryAccess::refuse();
            $values['instrument_code'] ??= $this->nextCode();
            $this->check($l, $values);
            $i = Instrument::query()->create([...$values, 'laboratory_id' => $l->id])->refresh();
            $this->codes->giveInstrument($i, $actor);
            $this->work->changed($i, $l->id, null, $i->operational_status, null, $actor);
            $this->work->log('instrument_added', "Added {$i->name} ({$i->instrument_code}) to {$l->name}", $i, null, $i->only(['name', 'instrument_code', 'manufacturer', 'serial_number']));
            $this->note($i, 'created');

            return $i;
        });
    }

    /** @param  array<string, mixed>  $values */
    public function update(User $actor, Instrument $instrument, array $values, int $version): Instrument
    {
        return $this->change($instrument, function (Instrument $i, Laboratory $l) use ($actor, $values, $version) {
            LaboratoryAccess::for($actor)->manages($l->id) || LaboratoryAccess::refuse();
            $i->requireVersion($version);
            $this->check($l, [...$i->only(['manufacturer', 'serial_number', 'no_serial_reason', 'instrument_code', 'responsible_id']), ...$values], $i->id);
            $this->work->save($i, $values, 'instrument_updated', "Changed {$i->name} of {$l->name}") && $this->note($i, 'updated');

            return $i;
        });
    }

    /** @param  array<string, mixed>  $v */
    private function check(Laboratory $l, array $v, ?int $except = null): void
    {
        $others = fn () => Instrument::query()->where('laboratory_id', $l->id)->when($except !== null, fn ($q) => $q->whereKeyNot($except));
        if (trim((string) ($v['serial_number'] ?? '')) === '') {
            trim((string) ($v['no_serial_reason'] ?? '')) !== '' || throw ValidationException::withMessages(['no_serial_reason' => ['Say why there is no serial number.']]);
        } else {
            $others()->where('serial_number', $v['serial_number'])->where(fn ($q) => ($v['manufacturer'] ?? null) === null ? $q->whereNull('manufacturer') : $q->where('manufacturer', $v['manufacturer']))->doesntExist()
                || throw ValidationException::withMessages(['serial_number' => ['This laboratory has an instrument with this manufacturer and serial number already.']]);
        }
        Instrument::query()->where('instrument_code', $v['instrument_code'])->when($except !== null, fn ($q) => $q->whereKeyNot($except))->doesntExist()
            || throw ValidationException::withMessages(['instrument_code' => ['This number is used in the organization already.']]);
        ($v['responsible_id'] ?? null) === null || $l->openMembers()->where('open_user_id', $v['responsible_id'])->exists() || throw ValidationException::withMessages(['responsible_id' => ['Choose a person of this laboratory.']]);
    }

    public function move(User $actor, Instrument $instrument, State $to, string $reason, int $version): Instrument
    {
        return $this->change($instrument, function (Instrument $i, Laboratory $l) use ($actor, $to, $reason, $version) {
            $access = LaboratoryAccess::for($actor);
            ($to === State::Retired ? $access->manages($l->id) : $access->works($l->id)) || LaboratoryAccess::refuse();
            $i->requireVersion($version);
            if (in_array($to, $i->operational_status->next(), true) && $to->works()) {
                $i->last_calibration_result !== 'failed' || throw new ApiException('Its last calibration failed. Write down a calibration that passed first.', 409, errorCode: 'calibration_failed');
                $to !== State::InUse || ! $i->calibrationIsLate($l->today()) || $i->openPermit()->exists() || throw self::late($i);
            }
            $this->set($i, $to, $reason, $actor);

            return $i;
        });
    }

    private function set(Instrument $i, State $to, string $reason, ?User $actor): void
    {
        $from = $i->operational_status;
        $this->work->move($i, $i->laboratory_id, 'operational_status', $to, $reason, $actor);
        $this->entry($i, Kind::State, ['text' => $reason, 'from_state' => $from->value, 'to_state' => $to->value], $actor);
        $this->work->log('instrument_state_changed', "{$i->name}: {$from->label()} to {$to->label()}", $i, ['state' => $from->value], ['state' => $to->value], $reason);
        $this->note($i, 'state');
    }

    private static function late(Instrument $i): ApiException
    {
        return new ApiException("The calibration of {$i->name} was due on {$i->next_calibration_date->toDateString()}. A laboratory manager can allow one use with a reason.", 409, errorCode: 'calibration_late');
    }

    /**
     * Whether it can be used now. The date is looked at here, so a job that stopped never lets
     * late work through. Call it with the laboratory locked.
     *
     * @return ?CalibrationPermit The permission that was used up by this
     */
    public function useNow(Instrument $i, Laboratory $l, User $actor): ?CalibrationPermit
    {
        $i->operational_status->works() || throw new ApiException("{$i->name} is ".mb_strtolower($i->operational_status->label()).', so it cannot be used.', 409, errorCode: 'instrument_not_available');
        $i->last_calibration_result !== 'failed' || throw new ApiException("The last calibration of {$i->name} failed, so it cannot be used.", 409, errorCode: 'calibration_failed');
        if (! $i->calibrationIsLate($l->today())) {
            return null;
        }
        $permit = CalibrationPermit::query()->where('open_instrument_id', $i->id)->lockForUpdate()->first() ?? throw self::late($i);
        $permit->forceFill(['open_instrument_id' => null, 'used_at' => now(), 'used_by' => $actor->id])->save();

        return $permit;
    }

    /** One use although the calibration is late. */
    public function permit(User $actor, Instrument $instrument, string $reason, string $key): CalibrationPermit
    {
        $key = LaboratoryWork::key($actor, $key);

        return $this->change($instrument, function (Instrument $i, Laboratory $l) use ($actor, $reason, $key) {
            LaboratoryAccess::for($actor)->manages($l->id) || LaboratoryAccess::refuse('Only a manager of this laboratory can allow this.');
            if (($before = LaboratoryWork::repeated(CalibrationPermit::class, $key) ?? $i->openPermit()->first()) !== null) {
                return $before;
            }
            $i->calibrationIsLate($l->today()) || throw ApiException::conflict('Its calibration is not late, so no permission is needed.');
            $i->last_calibration_result !== 'failed' || throw new ApiException('Its last calibration failed, so it cannot be used at all.', 409, errorCode: 'calibration_failed');
            $permit = CalibrationPermit::query()->create(['laboratory_id' => $l->id, 'instrument_id' => $i->id, 'reason' => $reason, 'was_due_on' => $i->next_calibration_date, 'granted_by' => $actor->id, 'open_instrument_id' => $i->id, 'request_key' => $key]);
            $this->work->log('calibration_override', "Allowed one use of {$i->name} with a late calibration", $i, null, ['was_due_on' => $i->next_calibration_date->toDateString()], $reason);
            $this->note($i, 'permit');

            return $permit;
        });
    }

    /** @param  array<string, mixed>  $v  kind, done_on, done_by, result, certificate_number, next_due_on, note */
    public function calibrate(User $actor, Instrument $instrument, array $v, string $key): InstrumentCalibration
    {
        $key = LaboratoryWork::key($actor, $key);

        return $this->change($instrument, function (Instrument $i, Laboratory $l) use ($actor, $v, $key) {
            LaboratoryAccess::for($actor)->works($l->id) || LaboratoryAccess::refuse();
            if (($before = LaboratoryWork::repeated(InstrumentCalibration::class, $key)) !== null) {
                return $before;
            }
            $i->operational_status !== State::Retired || throw ApiException::conflict('This instrument is retired.');
            $v['done_on'] <= $l->today() || throw ValidationException::withMessages(['done_on' => ['This day has not come yet.']]);
            $calibration = $v['kind'] === 'calibration';
            $interval = $calibration ? $i->calibration_interval_days : $i->maintenance_interval_days;
            // A failed one starts no new period.
            $next = $v['result'] === 'failed' ? null : ($v['next_due_on'] ?? ($interval === null ? null : Carbon::parse($v['done_on'])->addDays($interval)->toDateString()));
            $row = InstrumentCalibration::query()->create([...$v, 'next_due_on' => $next, 'laboratory_id' => $l->id, 'instrument_id' => $i->id, 'user_id' => $actor->id, 'request_key' => $key]);
            $this->entry($i, $calibration ? Kind::Calibration : Kind::Maintenance, ['happened_at' => now(), 'text' => trim(($v['result'] === 'failed' ? 'Failed' : 'Passed').", done on {$v['done_on']} by {$v['done_by']}. ".($v['note'] ?? '')), 'instrument_calibration_id' => $row->id], $actor);
            // One that is written down later than a newer one changes nothing today.
            $last = $i->calibrations()->where('kind', $v['kind'])->orderByDesc('done_on')->orderByDesc('id')->first();
            if ($last->is($row)) {
                $calibration ? $i->forceFill(['calibration_date' => $v['done_on'], 'last_calibration_result' => $v['result'], ...($v['result'] === 'passed' ? ['next_calibration_date' => $next] : [])])
                    : $i->forceFill(['maintenance_date' => $v['done_on'], 'next_maintenance_date' => $next]);
                $i->save();
                // A permission for a late calibration has no use any more.
                $calibration && $v['result'] === 'failed' && $i->operational_status !== State::OutOfService && $this->set($i, State::OutOfService, "The calibration of {$v['done_on']} failed.", $actor);
            }
            $this->work->log("instrument_{$v['kind']}", ($calibration ? 'Calibration' : 'Maintenance')." of {$i->name}: {$v['result']}", $i, null, ['done_on' => $v['done_on'], 'result' => $v['result'], 'next_due_on' => $next]);
            $this->note($i, $v['kind']);
            if ($calibration && $v['result'] === 'failed') {
                $n = $this->toReview($row)->count();
                $this->work->tell($this->work->managers($l), 'laboratory_due', "The calibration of {$i->name} failed", "{$l->name}: it is out of service. {$n} analyses since its last good calibration are listed for review.", "/dashboard/laboratories/instruments/{$i->id}", $actor);
            }

            return $row;
        });
    }

    /** Analyses between the last good calibration before this failed one, and the day it was found. Nothing about them is changed. @return Builder<AnalysisUse> */
    public function toReview(InstrumentCalibration $failed): Builder
    {
        $zone = $failed->laboratory->zone();
        $good = InstrumentCalibration::query()->where('instrument_id', $failed->instrument_id)->where('kind', 'calibration')->where('result', 'passed')->where(fn ($q) => $q->whereDate('done_on', '<', $failed->done_on->toDateString())->orWhere(fn ($same) => $same->whereDate('done_on', $failed->done_on->toDateString())->where('id', '<', $failed->id)))->orderByDesc('done_on')->value('done_on');

        return AnalysisUse::query()->where('instrument_id', $failed->instrument_id)->where('taken_at', '<=', $failed->created_at->copy()->utc())
            ->when($good !== null, fn ($q) => $q->where('taken_at', '>=', Carbon::parse($good->toDateString(), $zone)->utc()));
    }

    /** @param  array<string, mixed>  $v  kind, text, happened_at?, corrects_id? */
    public function write(User $actor, Instrument $instrument, array $v, string $key): InstrumentLog
    {
        $key = LaboratoryWork::key($actor, $key);

        return $this->change($instrument, function (Instrument $i, Laboratory $l) use ($actor, $v, $key) {
            LaboratoryAccess::for($actor)->works($l->id) || LaboratoryAccess::refuse();
            if (($before = LaboratoryWork::repeated(InstrumentLog::class, $key)) !== null) {
                return $before;
            }
            $corrected = ($v['corrects_id'] ?? null) === null ? null : ($i->logs()->find($v['corrects_id']) ?? throw ValidationException::withMessages(['corrects_id' => ['This entry is not in this logbook.']]));
            $kind = $corrected?->kind ?? Kind::from($v['kind']);
            $at = isset($v['happened_at']) ? Carbon::parse($v['happened_at']) : now();
            // What was done before the due date is only written down later.
            $corrected === null && $kind === Kind::Use && ($i->next_calibration_date === null || $l->dayOf($at) > $i->next_calibration_date->toDateString() || $l->dayOf($at) === $l->today()) && $this->useNow($i, $l, $actor);
            $row = $this->entry($i, $kind, ['text' => $v['text'], 'happened_at' => $at, 'corrects_id' => $corrected?->id, 'request_key' => $key], $actor);
            $this->note($i, 'log');

            return $row;
        });
    }

    /** Called by the analysis of a container. */
    public function used(Instrument $i, AnalysisUse $use, User $actor, string $text): void
    {
        $this->entry($i, Kind::Use, ['text' => $text, 'analysis_use_id' => $use->id], $actor);
        $this->note($i, 'log');
    }

    /** @param  array<string, mixed>  $values */
    private function entry(Instrument $i, Kind $kind, array $values, ?User $actor): InstrumentLog
    {
        return InstrumentLog::query()->create(['laboratory_id' => $i->laboratory_id, 'instrument_id' => $i->id, 'kind' => $kind, 'happened_at' => now(), 'user_id' => $actor?->id, ...$values]);
    }

    /** A new label, e.g. because the old one cannot be read; the old code is not valid any more. */
    public function relabel(User $actor, Instrument $instrument, string $reason): TrackingCode
    {
        return $this->change($instrument, function (Instrument $i, Laboratory $l) use ($actor, $reason) {
            LaboratoryAccess::for($actor)->manages($l->id) || LaboratoryAccess::refuse();
            $code = $this->codes->giveInstrument($i, $actor, $reason);
            $this->work->log('instrument_code_replaced', "Made a new label code for {$i->name}", $i, null, ['code' => $code->code], $reason);
            $this->note($i, 'code');

            return $code;
        });
    }

    /** @template T  @param  Closure(Instrument, Laboratory): T  $do  @return T */
    private function change(Instrument $instrument, Closure $do): mixed
    {
        return $this->work->in($instrument->laboratory_id, fn (Laboratory $l) => $do(Instrument::query()->lockForUpdate()->findOrFail($instrument->id), $l));
    }

    private function note(Instrument $i, string $type): void
    {
        $this->work->live->note($i->laboratory_id, 'instrument', $i->id, $type);
    }

    /** The numbers are unique in the whole organization, over all its laboratories. */
    private function nextCode(): string
    {
        for ($n = Instrument::query()->count() + 1; ; $n++) {
            if (Instrument::query()->where('instrument_code', $code = sprintf('INS-%04d', $n))->doesntExist()) {
                return $code;
            }
        }
    }
}

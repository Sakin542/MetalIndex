<?php

namespace App\Services\Samples;

use App\Enums\SampleStatus;
use App\Exceptions\ApiException;
use App\Models\Sample;
use App\Models\SampleStatusChange;
use App\Models\User;

/** Every change of a status goes through here, so none is without a line in the history. */
class SampleStatuses
{
    public function __construct(private readonly HoldingTimes $holding) {}

    /** The first status of a new sample. */
    public function start(Sample $sample, ?User $by, ?string $reason = null): void
    {
        $this->line($sample, null, $sample->status, $by, $reason);
    }

    /** Forward, as SampleStatus::next() allows. Call it with the row of the project locked. */
    public function move(Sample $sample, SampleStatus $to, ?User $by, ?string $reason = null): void
    {
        if (! in_array($to, $sample->status->next(), true)) {
            $next = $sample->status->next();
            throw new ApiException("A sample with the status {$sample->status->label()} cannot become {$to->label()}. "
                .($next === [] ? 'No other status follows.' : 'Possible: '.implode(', ', array_map(fn (SampleStatus $s) => $s->label(), $next)).'.'), 409, errorCode: 'status_not_allowed');
        }
        if ($to->needsReason() && trim((string) $reason) === '') {
            throw ApiException::unprocessable('Say why.', ['reason' => ['Say why the sample becomes '.$to->label().'.']]);
        }
        $this->set($sample, $to, $by, $reason);
    }

    /** What its containers say. Call it in the transaction that writes their custody events. */
    public function follow(Sample $sample, SampleStatus $to, ?User $by, ?string $reason): void
    {
        if ($sample->status->followsCustodyTo($to)) {
            $to === SampleStatus::Received && $sample->received_at_lab_at ??= now();
            $this->set($sample, $to, $by, $reason);
        }
    }

    /** One status back. The lines of the history stay, and a new one says why. */
    public function back(Sample $sample, User $by, string $reason): void
    {
        $this->set($sample, $this->before($sample) ?? throw ApiException::conflict('There is no status before this one.'), $by, $reason);
    }

    /** The status to go back to. Going back twice goes two steps back, not back and forth. */
    public function before(Sample $sample): ?SampleStatus
    {
        $way = [];
        foreach ($sample->statusChanges as $change) {
            count($way) > 1 && $way[count($way) - 2] === $change->to_status ? array_pop($way) : $way[] = $change->to_status;
        }

        return $way[count($way) - 2] ?? null;
    }

    private function set(Sample $sample, SampleStatus $to, ?User $by, ?string $reason): void
    {
        $from = $sample->status;
        $sample->status = $to;
        $sample->holding_ends_at = $this->holding->endsAt($sample);
        $sample->save();
        $this->line($sample, $from, $to, $by, $reason);
    }

    private function line(Sample $sample, ?SampleStatus $from, SampleStatus $to, ?User $by, ?string $reason): void
    {
        SampleStatusChange::query()->create(['sample_id' => $sample->id, 'from_status' => $from, 'to_status' => $to, 'reason' => $reason, 'user_id' => $by?->getKey()]);
        $sample->unsetRelation('statusChanges');
    }
}

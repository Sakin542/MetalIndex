<?php

namespace App\Services\Custody;

use App\Enums\CustodyEventType as Type;
use App\Enums\CustodyState;
use App\Enums\SampleStatus;
use App\Exceptions\ApiException;
use App\Models\CustodyEvent;
use App\Models\Project;
use App\Models\Sample;
use App\Models\SampleContainer;
use App\Models\User;

/**
 * What the field record and the status of a sample say about the custody of its containers.
 * The collection is the first entry: it points to the sample and copies nothing but who and when.
 * Call it with the project locked.
 */
class SampleCustody
{
    /** Where a container without an entry can still be at the beginning of its custody. */
    private const BEGINS = [SampleStatus::Collected, SampleStatus::Stored];

    public function __construct(private readonly Ledger $ledger) {}

    /** Whether the field record says who had it first, and since when. */
    public static function canBegin(Sample $sample): bool
    {
        return in_array($sample->status, self::BEGINS, true) && $sample->collected_by !== null && $sample->collected_at !== null;
    }

    /** After any change of a sample: the first entries are there and say what the field record says. */
    public function sync(User $actor, Project $project, Sample $sample): void
    {
        $containers = $sample->containers()->whereNull('parent_id')->get(['id', 'organization_id', 'sample_id', 'custody_sequence']);
        $begins = self::canBegin($sample);
        $ids = $containers->filter(fn (SampleContainer $c) => $c->custody_sequence > 0 || $begins)->modelKeys();
        if ($ids === []) {
            return;
        }
        $events = CustodyEvent::query()->whereIn('sample_container_id', $ids)->where('type', Type::Collected)->orderBy('id')->get()->groupBy('sample_container_id');
        $wrong = [];
        foreach ($ids as $id) {
            $all = $events[$id] ?? collect();
            $first = $all->whereNull('corrects_id')->last();
            $fix = $first === null ? null : $all->where('corrects_id', $first->id)->last();
            $stands = $first !== null && ! $fix?->did_not_happen;
            $now = $fix ?? $first;
            $same = $stands && $now->to_user_id === $sample->collected_by && $now->occurred_at->equalTo($sample->collected_at ?? $now->occurred_at);
            match (true) {
                $sample->isPlanned() => $stands && $wrong[$id] = ['corrects_id' => $first->id, 'did_not_happen' => true, 'note' => 'The sample is planned again.'],
                ! $stands => $begins && $wrong[$id] = [],
                default => $same || $sample->collected_by === null || $wrong[$id] = ['corrects_id' => $first->id, 'note' => 'The field record was corrected.'],
            };
        }
        if ($wrong === []) {
            return;
        }
        $this->ledger->within($actor, $project, function () use ($actor, $sample, $wrong) {
            foreach ($this->ledger->lock(array_keys($wrong)) as $c) {
                $values = $wrong[$c->id];
                $isOld = $sample->entered_at?->lt(now()->subMinute()) && $c->created_at->lt(now()->subMinute());
                $isFirst = $values === [];
                $this->ledger->write($actor, $c, Type::Collected, [
                    'to_user_id' => $sample->collected_by, 'occurred_at' => ($values['did_not_happen'] ?? false) ? now() : $sample->collected_at, 'source' => $isOld ? 'existing' : 'collection',
                    // Somebody wrote down something before the collection was entered.
                    'is_late' => $isFirst && $c->custody_state !== null, ...$values,
                ]);
                $isFirst && $c->custody_state === CustodyState::Held && $c->custody_sequence === 1 && $sample->status === SampleStatus::Stored
                    && $this->ledger->write($actor, $c, Type::Stored, ['source' => 'existing', 'location' => $c->storage_place]);
            }
        });
        $sample->refresh();
    }

    /** The status was set by hand, so its containers follow. */
    public function follow(User $actor, Project $project, Sample $sample, ?string $reason): void
    {
        if (! in_array($sample->status, [SampleStatus::Stored, SampleStatus::Lost, SampleStatus::Cancelled], true)) {
            return;
        }
        $this->ledger->within($actor, $project, function () use ($actor, $sample, $reason) {
            $containers = $this->ledger->lock($sample->containers()->pluck('id')->all());
            $sent = $sample->status === SampleStatus::Stored ? null : $containers->firstWhere('open_transfer_id', '!==', null);
            $sent === null || throw new ApiException("Container {$sent->number} is in the transfer {$sent->openTransfer->number}. Accept, refuse or cancel it first.", 409, errorCode: 'in_transfer');
            foreach ($containers as $c) {
                if ($sample->status === SampleStatus::Stored && $c->custody_state === CustodyState::Held && $c->open_transfer_id === null) {
                    $this->ledger->write($actor, $c, Type::Stored, ['source' => 'status', 'location' => $c->storage_place, 'note' => $reason]);
                } elseif ($sample->status === SampleStatus::Lost && $c->custody_state !== null && ! $c->custody_state->isEnded()) {
                    $this->ledger->because($reason);
                    $this->ledger->write($actor, $c, Type::Lost, ['source' => 'status', 'note' => $reason]);
                }
            }
        });
        $sample->refresh();
    }

    /** One status back: what follow() wrote did not happen. */
    public function goBack(User $actor, Project $project, Sample $sample, SampleStatus $from, string $reason): void
    {
        $type = match ($from) {
            SampleStatus::Stored => Type::Stored, SampleStatus::Lost => Type::Lost, default => null
        };
        if ($type === null) {
            return;
        }
        $to = $sample->status;
        $this->ledger->within($actor, $project, function () use ($actor, $sample, $type, $reason) {
            $this->ledger->because($reason);
            foreach ($this->ledger->lock($sample->containers()->pluck('id')->all()) as $c) {
                $newest = $c->custodyEvents()->whereNull('corrects_id')->reorder()->latest('id')->first();
                if ($newest?->type === $type && $newest->source === 'status' && $c->custodyEvents()->where('corrects_id', $newest->id)->where('did_not_happen', true)->doesntExist()) {
                    $this->ledger->write($actor, $c, $type, ['corrects_id' => $newest->id, 'did_not_happen' => true, 'note' => $reason]);
                }
            }
        });
        $sample->refresh();
        $sample->status === $to || throw new ApiException("Its containers say that the sample is {$sample->status->label()}. Write down what happened to them instead.", 409, errorCode: 'custody_says_otherwise');
    }
}

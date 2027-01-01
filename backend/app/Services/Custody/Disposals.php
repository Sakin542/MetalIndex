<?php

namespace App\Services\Custody;

use App\Enums\CustodyEventType as Type;
use App\Exceptions\ApiException;
use App\Models\CustodySeal;
use App\Models\Disposal;
use App\Models\Project;
use App\Models\SampleContainer;
use App\Models\User;
use App\Services\Projects\ProjectHistory;
use App\Support\Custody\CustodyRules;
use Illuminate\Support\Carbon;
use Illuminate\Validation\ValidationException;

/** The end of a container: one person asks, another one approves, then it is done. Also what protects a container: a seal, and the mark "do not dispose". */
class Disposals
{
    public function __construct(private readonly Ledger $ledger, private readonly ProjectHistory $history) {}

    public function request(User $actor, SampleContainer $container, string $reason, string $key): Disposal
    {
        $key = "{$actor->id}:{$key}";

        return $this->ledger->run($actor, $container->sample->project_id, function (Project $project) use ($actor, $container, $reason, $key) {
            if (($before = Disposal::query()->where('request_key', $key)->first()) !== null) {
                return $before; // sent twice
            }
            $c = $this->mine($actor, $container);
            $this->mayBeDisposed($c);
            Disposal::query()->where('open_container_id', $c->id)->doesntExist() || throw ApiException::conflict('Its disposal was requested already.');
            $disposal = Disposal::query()->create(['project_id' => $project->id, 'sample_container_id' => $c->id, 'open_container_id' => $c->id, 'state' => 'requested', 'reason' => $reason, 'requested_by' => $actor->id, 'request_key' => $key]);
            foreach ($project->activeManagers()->whereKeyNot($actor->id)->get() as $manager) {
                $this->ledger->tell($manager, 'disposal', 'A disposal waits for approval', Ledger::name($c), "{$actor->name}: {$reason}", '/dashboard/custody/disposal');
            }

            return $this->said($disposal, $c, 'disposal_requested', 'Requested the disposal of', $reason);
        });
    }

    /** By another person. Whoever asked can only take it back. */
    public function decide(User $actor, Disposal $disposal, bool $approve, ?string $note, int $version): Disposal
    {
        $own = $disposal->requested_by === $actor->id;
        $own || CustodyAccess::for($actor)->manages($disposal->project_id) || CustodyAccess::refuse('Only a Project Manager can decide about a disposal.');

        return $this->change($actor, $disposal, $version, function (Disposal $d, SampleContainer $c) use ($actor, $approve, $note, $own) {
            $d->state === 'requested' || ($d->state === 'approved' && ! $approve) || throw self::not($d);
            $own && $approve && throw new ApiException('You requested this disposal, so another person must approve it.', 403, errorCode: 'own_request');
            ! $approve && trim((string) $note) === '' && throw ValidationException::withMessages(['note' => ['Say why it is not disposed of.']]);
            $approve && $this->mayBeDisposed($c);
            $d->fill(['state' => $approve ? 'approved' : 'refused', 'open_container_id' => $approve ? $c->id : null, 'decided_by' => $actor->id, 'decided_at' => now(), 'decision_note' => $note]);
            $own || $this->ledger->tell($d->requester, 'disposal', $approve ? 'A disposal was approved' : 'A disposal was refused', Ledger::name($c), "{$actor->name}".($note === null ? '.' : ": {$note}"), '/dashboard/custody/disposal');

            return $this->said($d, $c, $approve ? 'disposal_approved' : 'disposal_refused', $approve ? 'Approved the disposal of' : 'Refused the disposal of', $note);
        });
    }

    /** @param  array{method: string, at?: ?string, note?: ?string}  $values */
    public function finish(User $actor, Disposal $disposal, array $values, int $version, string $key): Disposal
    {
        if (Ledger::repeated($actor, $key)) {
            return $disposal->refresh();
        }

        return $this->change($actor, $disposal, $version, function (Disposal $d, SampleContainer $c) use ($actor, $values, $key) {
            $d->state === 'approved' || throw self::not($d);
            $c = $this->mine($actor, $c);
            $this->mayBeDisposed($c);
            $at = isset($values['at']) ? Carbon::parse($values['at']) : now();
            $at->isFuture() && throw ValidationException::withMessages(['at' => ['This time is in the future.']]);
            $at->lt($d->decided_at->copy()->subMinute()) && throw ValidationException::withMessages(['at' => ['This is before the disposal was approved.']]);
            $at = $at->max($d->decided_at); // typed without seconds
            $this->ledger->because($d->reason);
            $this->ledger->write($actor, $c, Type::Disposed, ['occurred_at' => $at, 'note' => trim("{$values['method']}. ".($values['note'] ?? '')), 'request_key' => Ledger::key($actor, $key, $c->id)]);
            $d->fill(['state' => 'done', 'open_container_id' => null, 'method' => $values['method'], 'disposed_by' => $actor->id, 'disposed_at' => $at, 'note' => $values['note'] ?? null]);

            return $this->said($d, $c, 'disposal_done', 'Disposed of', $values['note'] ?? null);
        });
    }

    /** "Do not dispose". Whoever works with it can set the mark; only a manager takes it away. */
    public function hold(User $actor, SampleContainer $container, bool $on, string $reason, string $key): void
    {
        $this->ledger->run($actor, $container->sample->project_id, function () use ($actor, $container, $on, $reason, $key) {
            if (Ledger::repeated($actor, $key)) {
                return;
            }
            $c = $this->ledger->lock([$container->id])->first();
            $access = CustodyAccess::for($actor);
            $access->manages($c->sample->project_id) || ($on && $access->handles($c)) || CustodyAccess::refuse('Only a Project Manager can remove this mark.');
            $c->on_hold !== $on || throw ApiException::conflict($on ? 'This container has the mark already.' : 'This container does not have the mark.');
            $c->hold_reason = $on ? $reason : null;
            $this->ledger->write($actor, $c, $on ? Type::HoldSet : Type::HoldReleased, ['note' => $reason, 'request_key' => Ledger::key($actor, $key, $c->id)]);
            $this->history->add($c->sample, $on ? 'custody_hold_set' : 'custody_hold_released', Ledger::name($c).($on ? ' must not be disposed of' : ' may be disposed of again'), null, null, $reason);
        });
    }

    public function seal(User $actor, SampleContainer $container, string $number, string $key): void
    {
        $this->ledger->run($actor, $container->sample->project_id, function () use ($actor, $container, $number, $key) {
            if (Ledger::repeated($actor, $key)) {
                return;
            }
            $c = $this->mine($actor, $container);
            CustodySeal::query()->where('number', $number)->doesntExist() || throw ValidationException::withMessages(['number' => ['This seal number was used already.']]);
            CustodySeal::query()->create(['number' => $number, 'sample_container_id' => $c->id, 'applied_by' => $actor->id, 'applied_at' => now()]);
            $this->ledger->write($actor, $c, Type::Sealed, ['seal_number' => $number, 'request_key' => Ledger::key($actor, $key, $c->id)]);
            $this->history->add($c->sample, 'custody_seal_added', Ledger::name($c)." got the seal {$number}");
        });
    }

    /** With this person, or in a place where they work. */
    private function mine(User $actor, SampleContainer $container): SampleContainer
    {
        $c = $this->ledger->lock([$container->id])->first();
        CustodyAccess::for($actor)->handles($c) || CustodyAccess::refuse();
        $c->holder_id === null || $c->holder_id === $actor->id || throw new ApiException("{$c->holder->name} has this container now.", 409, errorCode: 'holder_changed');
        $c->outside_holder === null || throw new ApiException("{$c->outside_holder} has it.", 409, errorCode: 'holder_changed');

        return $c;
    }

    private function mayBeDisposed(SampleContainer $c): void
    {
        $c->on_hold && throw new ApiException("This container is marked \"Hold, do not dispose\": {$c->hold_reason}", 409, errorCode: 'on_hold');
        $why = CustodyRules::refuse(Type::Disposed, $c->getAttributes(), $c->openTransfer?->number);
        $why === null || throw new ApiException($why, 409, errorCode: 'custody_not_allowed');
    }

    /** @param  \Closure(Disposal, SampleContainer): Disposal  $change */
    private function change(User $actor, Disposal $disposal, int $version, \Closure $change): Disposal
    {
        return $this->ledger->run($actor, $disposal->project_id, function () use ($disposal, $version, $change) {
            $d = Disposal::query()->lockForUpdate()->with('requester')->findOrFail($disposal->id);
            $d->requireVersion($version);

            return $change($d, $this->ledger->lock([$d->sample_container_id])->first());
        });
    }

    private function said(Disposal $d, SampleContainer $c, string $action, string $what, ?string $reason): Disposal
    {
        $d->save();
        $this->history->add($c->sample, $action, "{$what} ".lcfirst(Ledger::name($c)), null, null, $reason);
        $this->ledger->about('disposal', $d->id, $d->version, $c->sample_id);

        return $d;
    }

    private static function not(Disposal $d): ApiException
    {
        return new ApiException("This disposal is {$d->state} already.", 409, errorCode: 'disposal_state');
    }
}

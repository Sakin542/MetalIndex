<?php

namespace App\Services\Custody;

use App\Enums\CustodyCondition;
use App\Enums\CustodyEventType as Type;
use App\Enums\CustodyProblemKind;
use App\Enums\ItemResult;
use App\Enums\TransferState as State;
use App\Enums\TransferType;
use App\Exceptions\ApiException;
use App\Models\CustodySeal;
use App\Models\LaboratoryMember;
use App\Models\Project;
use App\Models\SampleContainer;
use App\Models\SampleTransfer;
use App\Models\SampleTransferItem;
use App\Models\User;
use App\Services\Projects\ProjectHistory;
use Closure;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Handing containers over, from the draft to the acceptance. Until the receiver accepts, the
 * sender stays responsible. What a laboratory does on arrival: Receipts.
 */
class Transfers
{
    public function __construct(private readonly Ledger $ledger, private readonly Numbers $numbers, private readonly TransferChecks $checks, private readonly TransferSigning $signing, private readonly ProjectHistory $history) {}

    /**
     * A new draft, or other content of one.
     *
     * @param  array<string, mixed>  $values  Columns of SampleTransfer::CONTENT
     * @param  list<array{id: int, cooler?: ?string}>  $containers
     */
    public function save(User $actor, int $projectId, ?SampleTransfer $draft, array $values, array $containers, ?int $version, string $key): SampleTransfer
    {
        $key = "{$actor->id}:{$key}";

        return $this->ledger->run($actor, $projectId, function (Project $project) use ($actor, $draft, $values, $containers, $version, $key) {
            if ($draft === null && ($before = SampleTransfer::query()->where('request_key', $key)->first()) !== null) {
                return $before; // sent twice
            }
            $ids = array_map(fn (array $c) => (int) $c['id'], $containers);
            $found = SampleContainer::query()->visibleTo($actor)->whereKey($ids)->with('sample:id,organization_id,project_id')->get();
            $found->count() === count($ids) && $found->every(fn (SampleContainer $c) => $c->sample->project_id === $project->id) || throw ValidationException::withMessages(['containers' => ['Sample not found, or it belongs to another project.']]);
            $sides = $found->pluck('laboratory_id')->unique();
            $sides->count() === 1 || throw ValidationException::withMessages(['containers' => ['All containers of a transfer come from the same place.']]);
            CustodyAccess::for($actor)->sends($project->id, $sides->first()) || CustodyAccess::refuse();

            $transfer = $draft === null ? new SampleTransfer(['project_id' => $project->id, 'state' => State::Draft, 'transferred_by' => $actor->id, 'request_key' => $key]) : $this->locked($draft);
            if ($draft !== null) {
                $transfer->state === State::Draft || throw self::not($transfer, 'changed');
                $transfer->transferred_by === $actor->id || CustodyAccess::refuse('Only the person who made this draft can change it.');
                $transfer->requireVersion((int) $version);
            }
            $transfer->fill([...array_intersect_key($values, array_flip(SampleTransfer::CONTENT)), 'from_laboratory_id' => $sides->first()]);
            // Who accepts it for a storage place is the person responsible for it.
            $transfer->type === TransferType::Storage && $transfer->to_user_id = $transfer->toPlace()->value('responsible_id');
            $transfer->number ??= $this->numbers->next('TR-{year}-{number}', fn (string $text) => SampleTransfer::query()->where('number', $text)->exists());
            $draft === null ? $transfer->save() : $this->touch($transfer);
            $transfer->items()->delete();
            SampleTransferItem::query()->insert(array_map(fn (array $c) => ['organization_id' => $transfer->organization_id, 'sample_transfer_id' => $transfer->id, 'sample_container_id' => (int) $c['id'], 'cooler' => $c['cooler'] ?? null, 'created_at' => now(), 'updated_at' => now()], $containers));
            $draft === null && $this->history->add($transfer, 'transfer_created', "Prepared the transfer {$transfer->number}", null, ['containers' => count($ids)]);
            $this->ledger->about('transfer', $transfer->id, $transfer->version);

            return $transfer;
        });
    }

    /** @return array{errors: list<string>, warnings: list<string>, items: array<int, array{errors: list<string>, warnings: list<string>}>} */
    public function check(SampleTransfer $t): array
    {
        return $this->checks->of($t->loadMissing(['toLaboratory', 'toPlace', 'toUser']), $this->containersOf($t)->with(['sample', 'openTransfer', 'holder:id,name', 'place', 'code'])->get(), $t->sender);
    }

    /**
     * @param  array<string, mixed>  $signature
     * @param  list<string>  $seals  Numbers of the seals on the coolers
     */
    public function send(User $actor, SampleTransfer $transfer, int $version, array $signature, array $seals, ?string $reason, string $key): SampleTransfer
    {
        return $this->signing->with($actor, $signature, fn (Closure $sign) => $this->act($actor, $transfer, $key, function (SampleTransfer $t, Project $project) use ($actor, $version, $seals, $reason, $key, $sign) {
            $access = CustodyAccess::for($actor);
            $t->transferred_by === $actor->id || CustodyAccess::refuse('Only the person who has the containers can send them.');
            $access->sends($project->id, $t->from_laboratory_id) || CustodyAccess::refuse();
            self::may($t, State::Sent, 'sent');
            $t->requireVersion($version);
            $t->type->toLaboratory() && $access->requireRunning($project);

            $containers = $this->ledger->lock($t->items->pluck('sample_container_id')->all());
            $containers->load('code');
            $found = $this->checks->of($t->load(['toLaboratory', 'toPlace', 'toUser']), $containers, $actor);
            $named = fn (string $what) => collect($found['items'])->flatMap(fn (array $i, int $id) => array_map(fn (string $text) => Ledger::name($containers->firstWhere('id', $id)).": {$text}", $i[$what]))->all();
            [$errors, $warnings] = [[...$found['errors'], ...$named('errors')], [...$found['warnings'], ...$named('warnings')]];
            $errors === [] || throw new ApiException('This transfer cannot be sent yet.', 422, ['transfer' => $errors], errorCode: 'transfer_not_ready');
            $warnings === [] || self::filled($reason) || throw new ApiException('There are warnings. Say why it is sent anyway.', 422, ['warning_reason' => $warnings], errorCode: 'needs_reason');

            $t->fill(['warnings' => $warnings ?: null, 'warning_reason' => $warnings === [] ? null : $reason, 'sent_at' => now()]);
            $this->to($t, State::Sent);
            $this->seal($actor, $t, $seals);
            $sign($t, 'sender');
            $t->items()->update(['open_container_id' => DB::raw('sample_container_id')]);
            foreach ($containers as $c) {
                $this->ledger->write($actor, $c, Type::Sent, ['sample_transfer_id' => $t->id, 'temperature' => $t->departure_temperature, 'seal_number' => $seals[0] ?? null, 'location' => $t->from_location, 'request_key' => Ledger::key($actor, $key, $c->id)]);
            }
            foreach ($this->receivers($t) as $person) {
                $this->tell($person, $t, 'transfer', $t->type->toLaboratory() ? 'A transfer is on the way to your laboratory' : 'A transfer waits for you', "{$actor->name} sent {$containers->count()} ".($containers->count() === 1 ? 'container' : 'containers').'.');
            }
            $this->note($t, 'transfer_sent', "Sent the transfer {$t->number}", $t->warning_reason, ['containers' => $containers->count()]);
        }));
    }

    /** An outside carrier has no account, so the sender writes down who took it. @param  array<string, mixed>  $values  carrier_name, carrier_person, carrier_proof, tracking_number, at */
    public function pickUp(User $actor, SampleTransfer $transfer, array $values, string $key): SampleTransfer
    {
        return $this->act($actor, $transfer, $key, function (SampleTransfer $t) use ($actor, $values, $key) {
            $this->requireSender($actor, $t);
            self::may($t, State::InTransit, 'picked up');
            $at = self::happened($t, $values['at'] ?? null);
            $t->fill([...array_intersect_key($values, array_flip(['carrier_name', 'carrier_person', 'carrier_proof', 'tracking_number'])), 'picked_up_at' => $at]);
            $this->to($t, State::InTransit);
            $this->each($t, fn (SampleContainer $c) => $this->ledger->write($actor, $c, Type::PickedUp, ['sample_transfer_id' => $t->id, 'outside_holder' => $t->carrier_name, 'occurred_at' => $at, 'request_key' => Ledger::key($actor, $key, $c->id)]));
            $this->note($t, 'transfer_picked_up', "{$t->carrier_name} picked up the transfer {$t->number}");
        });
    }

    /** A laboratory without accounts received it: the sender writes down who, when and the proof. @param  array<string, mixed>  $values  outside_name, outside_organization, outside_proof, at */
    public function handOver(User $actor, SampleTransfer $transfer, array $values, string $key): SampleTransfer
    {
        return $this->act($actor, $transfer, $key, function (SampleTransfer $t) use ($actor, $values, $key) {
            $this->requireSender($actor, $t);
            $t->type->toLaboratory() || throw ApiException::conflict('This transfer is accepted by its receiver.');
            LaboratoryMember::query()->whereNotNull('open_user_id')->where('laboratory_id', $t->to_laboratory_id)->doesntExist() || throw ApiException::conflict("{$t->toLaboratory->name} has people with an account, so they receive it themselves.");
            self::may($t, State::Received, 'received');
            $at = self::happened($t, $values['at'] ?? null);
            $t->fill(array_intersect_key($values, array_flip(['outside_name', 'outside_organization', 'outside_proof'])));
            $this->each($t, function (SampleContainer $c, SampleTransferItem $i) use ($actor, $t, $at, $key) {
                $i->fill(['result' => ItemResult::Accepted, 'open_container_id' => null, 'laboratory_id' => $t->to_laboratory_id, 'decided_by' => $actor->id, 'decided_at' => now()])->save();
                $this->ledger->write($actor, $c, Type::Received, ['sample_transfer_id' => $t->id, 'laboratory_id' => $t->to_laboratory_id, 'outside_holder' => $t->toLaboratory->name, 'occurred_at' => $at, 'note' => 'Written down by the sender. Not verified by login.', 'request_key' => Ledger::key($actor, $key, $c->id)]);
            });
            $this->settle($t);
            $this->note($t, 'transfer_handed_over', "Handed the transfer {$t->number} over to {$t->toLaboratory->name} (not verified by login)");
        });
    }

    /**
     * From person to person, to storage, and back from a laboratory. Every container needs its own answer.
     *
     * @param  array<int, array{result: string, reason?: ?string, condition?: ?string, temperature?: mixed}>  $answers  By container
     * @param  array<string, mixed>  $signature
     */
    public function accept(User $actor, SampleTransfer $transfer, int $version, array $answers, array $signature, string $key): SampleTransfer
    {
        return $this->signing->with($actor, $signature, fn (Closure $sign) => $this->act($actor, $transfer, $key, function (SampleTransfer $t) use ($actor, $version, $answers, $key, $sign) {
            $t->type->toLaboratory() && throw ApiException::conflict('A laboratory receives this transfer with a check of each container.');
            CustodyAccess::for($actor)->receives($t) || CustodyAccess::refuse('Only the person it is meant for can accept this transfer.');
            self::may($t, State::Received, 'accepted');
            $t->requireVersion($version);
            $open = $t->items->whereNotNull('open_container_id')->keyBy('sample_container_id');
            $missing = $open->keys()->diff(array_keys($answers));
            $missing->isEmpty() && array_diff(array_keys($answers), $open->keys()->all()) === [] || throw ValidationException::withMessages(['items' => ['Say for each container of this transfer whether you accept it.']]);

            $this->each($t, function (SampleContainer $c, SampleTransferItem $i) use ($actor, $t, $answers, $key) {
                $a = $answers[$c->id];
                $result = ItemResult::from($a['result']);
                $condition = isset($a['condition']) ? CustodyCondition::from($a['condition']) : null;
                ($result === ItemResult::Refused || $condition?->isProblem()) && ! self::filled($a['reason'] ?? null) && throw ValidationException::withMessages(['items' => [Ledger::name($c).': say what is wrong.']]);
                $i->fill(['result' => $result, 'reason' => $a['reason'] ?? null, 'condition' => $condition, 'arrival_temperature' => $a['temperature'] ?? null, 'open_container_id' => $result === ItemResult::Missing ? $c->id : null, 'decided_by' => $actor->id, 'decided_at' => now()])->save();
                $place = $t->to_storage_place_id;
                $this->ledger->write($actor, $c, match ($result) {
                    ItemResult::Accepted => Type::Accepted, ItemResult::Refused => Type::Refused, ItemResult::Missing => Type::Missing,
                }, [
                    'sample_transfer_id' => $t->id, 'condition' => $condition, 'temperature' => $a['temperature'] ?? null, 'note' => $a['reason'] ?? null, 'request_key' => Ledger::key($actor, $key, $c->id),
                    ...($result === ItemResult::Accepted ? ['to_user_id' => $place === null ? $actor->id : null, 'storage_place_id' => $place, 'laboratory_id' => $t->type === TransferType::Return ? null : $t->from_laboratory_id] : []),
                ]);
                $result === ItemResult::Missing && $this->missing($t, $c);
            });
            $t->received_by = $actor->id;
            $this->settle($t);
            $sign($t, 'receiver');
            $this->answered($t, $actor);
        }));
    }

    public function refuse(User $actor, SampleTransfer $transfer, string $reason, string $key): SampleTransfer
    {
        return $this->act($actor, $transfer, $key, function (SampleTransfer $t) use ($actor, $reason, $key) {
            CustodyAccess::for($actor)->receives($t) || CustodyAccess::refuse('Only the receiver can refuse this transfer.');
            self::may($t, State::Refused, 'refused');
            $this->stop($actor, $t, Type::Refused, ItemResult::Refused, $reason, $key);
            $this->note($t, 'transfer_refused', "Refused the transfer {$t->number}", $reason);
            $t->sender === null || $this->tell($t->sender, $t, 'transfer', 'A transfer was refused', "{$actor->name}: {$reason}");
        });
    }

    /** Until the first container was accepted or the carrier has it. */
    public function cancel(User $actor, SampleTransfer $transfer, ?string $reason, string $key): SampleTransfer
    {
        return $this->act($actor, $transfer, $key, function (SampleTransfer $t) use ($actor, $reason, $key) {
            $this->requireSender($actor, $t);
            $wasSent = $t->state !== State::Draft;
            self::may($t, State::Cancelled, 'cancelled');
            $wasSent && ! self::filled($reason) && throw ValidationException::withMessages(['reason' => ['Say why the transfer is cancelled.']]);
            $this->stop($actor, $t, Type::Cancelled, ItemResult::Cancelled, $reason, $key);
            $this->note($t, 'transfer_cancelled', "Cancelled the transfer {$t->number}", $reason);
            foreach ($wasSent ? $this->receivers($t) : [] as $person) {
                $person->is($actor) || $this->tell($person, $t, 'transfer', 'A transfer was cancelled', "{$actor->name}: {$reason}");
            }
        });
    }

    /** What happened to a container that did not arrive: it is lost, or it was never in the box. @param  'lost'|'not_sent'  $what */
    public function resolve(User $actor, SampleTransfer $transfer, int $container, string $what, string $reason, string $key): SampleTransfer
    {
        return $this->act($actor, $transfer, $key, function (SampleTransfer $t) use ($actor, $container, $what, $reason, $key) {
            $this->requireSender($actor, $t);
            $item = $t->items->firstWhere('sample_container_id', $container);
            $item?->result === ItemResult::Missing && $item->open_container_id !== null || throw ApiException::conflict('This container is not missing any more.');
            $c = $this->ledger->lock([$container])->first();
            $isLost = $what === 'lost';
            $item->fill(['result' => $isLost ? ItemResult::Lost : ItemResult::Cancelled, 'reason' => $reason, 'open_container_id' => null])->save();
            $isLost && $this->ledger->because($reason);
            $this->ledger->write($actor, $c, $isLost ? Type::Lost : Type::Cancelled, ['sample_transfer_id' => $t->id, 'note' => $reason, 'request_key' => Ledger::key($actor, $key, $c->id)]);
            $this->settle($t->load('items'));
            $this->note($t, 'transfer_container_resolved', Ledger::name($c).($isLost ? ' was lost in the transfer ' : ' was not in the transfer ').$t->number, $reason);
        });
    }

    /** One action: the same key twice is done once, and the open pages hear of it once. @param  Closure(SampleTransfer, Project): void  $work */
    public function act(User $actor, SampleTransfer $transfer, string $key, Closure $work): SampleTransfer
    {
        $this->ledger->run($actor, $transfer->project_id, function (Project $project) use ($actor, $transfer, $key, $work) {
            $t = $this->locked($transfer);
            if ($t->sent_at !== null && Ledger::repeated($actor, $key)) {
                return;
            }
            $work($t, $project);
            $this->touch($t);
            $this->ledger->about('transfer', $t->id, $t->version);
        });

        return $transfer->refresh();
    }

    private function locked(SampleTransfer $transfer): SampleTransfer
    {
        return SampleTransfer::query()->lockForUpdate()->with(['items', 'sender:id,name,status'])->findOrFail($transfer->id);
    }

    /** A new version, also when only its containers changed. */
    private function touch(SampleTransfer $t): void
    {
        $t->setAttribute('version', $t->version + 1); // HasVersion sets the next number
        $t->save();
    }

    private static function may(SampleTransfer $t, State $to, string $done): void
    {
        $t->completed_at === null && in_array($to, $t->state->next(), true) || throw self::not($t, $done);
    }

    private static function not(SampleTransfer $t, string $done): ApiException
    {
        return new ApiException("The transfer {$t->number} is {$t->state->label()}, so it cannot be {$done}.", 409, errorCode: 'transfer_state');
    }

    private function to(SampleTransfer $t, State $state): void
    {
        $state === $t->state || in_array($state, $t->state->next(), true) || throw self::not($t, strtolower($state->label()));
        $t->state = $state;
    }

    /** Where the transfer is after some containers were answered. */
    public function settle(SampleTransfer $t): void
    {
        $taken = $t->items->filter(fn (SampleTransferItem $i) => in_array($i->result, ItemResult::OF_LABORATORY, true))->count();
        if ($t->items->whereNotNull('open_container_id')->isNotEmpty()) {
            $this->to($t, State::PartlyReceived);

            return;
        }
        $t->completed_at = now();
        $this->to($t, match (true) {
            $taken === $t->items->count() => State::Received, $taken > 0 || $t->state === State::PartlyReceived => State::PartlyReceived,
            $t->items->contains('result', ItemResult::Refused) => State::Refused, default => State::Cancelled,
        });
    }

    private function stop(User $actor, SampleTransfer $t, Type $type, ItemResult $result, ?string $reason, string $key): void
    {
        $t->state === State::Draft || $this->each($t, function (SampleContainer $c, SampleTransferItem $i) use ($actor, $t, $type, $result, $reason, $key) {
            $i->fill(['result' => $result, 'open_container_id' => null, 'decided_by' => $actor->id, 'decided_at' => now()])->save();
            $this->ledger->write($actor, $c, $type, ['sample_transfer_id' => $t->id, 'note' => $reason, 'request_key' => Ledger::key($actor, $key, $c->id)]);
        });
        $t->fill(['stop_reason' => $reason, 'completed_at' => now()]);
        $this->to($t, $type === Type::Refused ? State::Refused : State::Cancelled);
    }

    /** The containers that are still open, locked. @param  Closure(SampleContainer, SampleTransferItem): mixed  $work */
    public function each(SampleTransfer $t, Closure $work): void
    {
        $items = $t->items->whereNotNull('open_container_id')->keyBy('sample_container_id');
        foreach ($this->ledger->lock($items->keys()->all()) as $c) {
            $work($c, $items[$c->id]);
        }
    }

    public function missing(SampleTransfer $t, SampleContainer $c): void
    {
        $this->ledger->problem(CustodyProblemKind::Missing, Ledger::name($c)." was not in the transfer {$t->number} when it arrived.", "missing:{$t->id}:{$c->id}", $c, $t->id);
    }

    /** The sender hears what the receiver found. */
    public function answered(SampleTransfer $t, User $actor): void
    {
        $counts = $t->items->countBy(fn (SampleTransferItem $i) => $i->result->value);
        $text = $counts->map(fn (int $n, string $result) => "{$n} ".mb_strtolower(ItemResult::from($result)->label()))->implode(', ');
        $t->sender === null || $t->sender->is($actor) || $this->tell($t->sender, $t, 'transfer', 'A transfer was answered', "{$actor->name}: {$text}.");
        $this->note($t, 'transfer_answered', "Received the transfer {$t->number}", null, $counts->all());
    }

    /** @param  array<string, mixed>|null  $new */
    public function note(SampleTransfer $t, string $action, string $text, ?string $reason = null, ?array $new = null): void
    {
        $this->history->add($t, $action, $text, null, $new, $reason);
    }

    public function tell(User $person, SampleTransfer $t, string $kind, string $title, string $text): void
    {
        $this->ledger->tell($person, $kind, $title, $t->number, $text, "/dashboard/custody/transfers/{$t->id}");
    }

    /** Who should accept it. @return Collection<int, User> */
    public function receivers(SampleTransfer $t): Collection
    {
        return $t->type->toLaboratory()
            ? User::query()->whereIn('id', LaboratoryMember::query()->select('open_user_id')->whereNotNull('open_user_id')->where('laboratory_id', $t->to_laboratory_id))->get()->filter(fn (User $u) => $u->isActive() && CustodyAccess::for($u)->receives($t))->values()
            : User::query()->whereKey($t->to_user_id)->get();
    }

    private function requireSender(User $actor, SampleTransfer $t): void
    {
        $access = CustodyAccess::for($actor);
        $t->transferred_by === $actor->id && $access->sends($t->project_id, $t->from_laboratory_id) || $access->manages($t->project_id) || CustodyAccess::refuse('Only the sender or a Project Manager can do this.');
    }

    /** @param  list<string>  $numbers */
    private function seal(User $actor, SampleTransfer $t, array $numbers): void
    {
        foreach ($numbers as $number) {
            CustodySeal::query()->where('number', $number)->doesntExist() || throw ValidationException::withMessages(['seals' => ["The seal number {$number} was used already."]]);
            CustodySeal::query()->create(['number' => $number, 'sample_transfer_id' => $t->id, 'applied_by' => $actor->id, 'applied_at' => now()]);
        }
    }

    /** When somebody else took it: not in the future, and not before it was sent. */
    private static function happened(SampleTransfer $t, ?string $at): Carbon
    {
        $at = $at === null ? now() : Carbon::parse($at);
        $at->isFuture() && throw ValidationException::withMessages(['at' => ['This time is in the future.']]);
        $at->lt($t->sent_at->copy()->subMinute()) && throw ValidationException::withMessages(['at' => ['This is before the transfer was sent.']]);

        return $at->max($t->picked_up_at ?? $t->sent_at); // typed without seconds
    }

    private function containersOf(SampleTransfer $t): Builder
    {
        return SampleContainer::query()->withTrashed()->whereIn('id', $t->items()->reorder()->select('sample_container_id'));
    }

    private static function filled(?string $text): bool
    {
        return trim((string) $text) !== '';
    }
}

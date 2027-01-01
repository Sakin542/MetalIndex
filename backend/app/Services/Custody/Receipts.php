<?php

namespace App\Services\Custody;

use App\Enums\CustodyCondition;
use App\Enums\CustodyEventType as Type;
use App\Enums\CustodyProblemKind as Kind;
use App\Enums\ItemResult;
use App\Enums\TransferState as State;
use App\Exceptions\ApiException;
use App\Models\Laboratory;
use App\Models\SampleContainer;
use App\Models\SampleTransfer;
use App\Models\SampleTransferItem;
use App\Models\StoragePlace;
use App\Models\TemperatureEntry;
use App\Models\TrackingCode;
use App\Models\User;
use App\Services\Organizations\OrganizationSettingsService;
use App\Services\Samples\HoldingTimes;
use App\Services\Tracking\Scans;
use App\Support\Tenancy\TenantContext;
use App\Support\Tracking\CodeFormat;
use Closure;
use Illuminate\Support\Carbon;
use Illuminate\Validation\ValidationException;

/**
 * What a laboratory does when a transfer arrives: count, check, decide and sign. Several people
 * can do it together. Custody only changes with the signature.
 */
class Receipts
{
    public function __construct(
        private readonly Transfers $transfers, private readonly Ledger $ledger, private readonly TransferSigning $signing, private readonly Scans $scans, private readonly HoldingTimes $holding,
        private readonly OrganizationSettingsService $settings, private readonly Numbers $numbers, private readonly StorageService $storage,
    ) {}

    /**
     * One scan. A container is counted once, whoever scans it.
     *
     * @return array{result: 'found'|'repeat'|'done'|'unexpected', container_id: ?int, message: string}
     */
    public function scan(User $actor, SampleTransfer $transfer, string $text): array
    {
        $this->requireReceiver($actor, $transfer);
        try {
            $container = $this->scans->find($actor, $text)->container;
        } catch (ApiException $e) {
            // It is here although nobody sent it. The laboratory only hears that it was not found.
            $hidden = $e->status() === 404 && ($code = CodeFormat::read($text)) !== null ? TrackingCode::query()->where('code', $code)->whereNotNull('sample_container_id')->first() : null;
            $hidden === null || $this->unexpected($actor, $transfer, SampleContainer::query()->withTrashed()->findOrFail($hidden->sample_container_id));
            throw $e;
        }
        if ($container === null) {
            throw Scans::notFound();
        }
        if (! $transfer->items()->where('sample_container_id', $container->id)->exists()) {
            $this->unexpected($actor, $transfer, $container);

            return ['result' => 'unexpected', 'container_id' => $container->id, 'message' => 'Not in this transfer. It was written down as a problem and not added.'];
        }
        $result = 'done';
        $this->work($actor, $transfer, function (SampleTransfer $t) use ($actor, $container, &$result): bool {
            $item = $t->items->firstWhere('sample_container_id', $container->id);
            $result = match (true) {
                $item->open_container_id === null => 'done', $item->counted_at !== null => 'repeat', default => 'found'
            };
            $result !== 'found' || $item->fill(['counted_by' => $actor->id, 'counted_at' => now()])->save();

            return $result === 'found';
        });

        return ['result' => $result, 'container_id' => $container->id, 'message' => ['found' => 'Received.', 'repeat' => 'Counted already.', 'done' => 'This container was answered already.'][$result]];
    }

    /** Takes back a scan that was a mistake. */
    public function uncount(User $actor, SampleTransfer $transfer, int $container): void
    {
        $this->work($actor, $transfer, function (SampleTransfer $t) use ($container): bool {
            $item = $t->items->firstWhere('sample_container_id', $container);
            $item?->counted_at !== null && $item->open_container_id !== null || throw ApiException::conflict('This container is not counted, or it was answered already.');

            return $item->fill([...array_fill_keys(SampleTransferItem::CHECKS, null), 'counted_by' => null, 'counted_at' => null])->save();
        });
    }

    /** What was looked at, for one container or for several that are alike. @param  list<int>  $containers  @param  array<string, mixed>  $values  Of SampleTransferItem::CHECKS */
    public function check(User $actor, SampleTransfer $transfer, array $containers, array $values): void
    {
        $this->work($actor, $transfer, function (SampleTransfer $t) use ($containers, $values): bool {
            foreach ($containers as $id) {
                $item = $t->items->firstWhere('sample_container_id', $id);
                $item?->counted_at !== null && $item->open_container_id !== null || throw ApiException::conflict('Scan the container before you check it.');
                $number = $values['laboratory_number'] ?? null;
                if ($number !== null) {
                    count($containers) === 1 || throw ValidationException::withMessages(['laboratory_number' => ['Every container has its own number.']]);
                    SampleTransferItem::query()->where('laboratory_id', $t->to_laboratory_id)->where('laboratory_number', $number)->whereKeyNot($item->id)->doesntExist()
                        || throw ValidationException::withMessages(['laboratory_number' => ['This laboratory uses this number already.']]);
                }
                $item->fill([...array_intersect_key($values, array_flip(SampleTransferItem::CHECKS)), ...($number === null ? [] : ['laboratory_id' => $t->to_laboratory_id])])->save();
            }

            return true;
        });
    }

    /** The temperature of a cooler on arrival. @param  array<string, mixed>  $values  cooler, value, thermometer, measured_at, note */
    public function temperature(User $actor, SampleTransfer $transfer, array $values, string $key): void
    {
        $key = "{$actor->id}:{$key}";
        $this->work($actor, $transfer, function (SampleTransfer $t) use ($actor, $values, $key): bool {
            if (TemperatureEntry::query()->where('request_key', $key)->exists()) {
                return false;
            }
            [$min, $max] = $this->range($t->toLaboratory);
            $entry = TemperatureEntry::query()->create([...$values, 'sample_transfer_id' => $t->id, 'measured_at' => $values['measured_at'] ?? now(), 'range_min' => $min, 'range_max' => $max, 'is_outside' => self::outside($values['value'], $min, $max), 'user_id' => $actor->id, 'request_key' => $key]);
            $entry->is_outside && $this->ledger->problem(Kind::Temperature, (self::filled($entry->cooler) ? "Cooler {$entry->cooler}" : 'The cooler')." of the transfer {$t->number} arrived with ".(float) $entry->value.' °C. Accepted: '.self::words($min, $max).'.', "temperature:{$entry->id}", transferId: $t->id, projectId: $t->project_id);

            return true;
        });
    }

    /** The signature completes the receipt of everything that was counted. What is missing can still be received later. @param  array<string, mixed>  $signature */
    public function finish(User $actor, SampleTransfer $transfer, int $version, ?int $place, array $signature, string $key): SampleTransfer
    {
        $this->requireReceiver($actor, $transfer);

        return $this->signing->with($actor, $signature, fn (Closure $sign) => $this->transfers->act($actor, $transfer, $key, function (SampleTransfer $t) use ($actor, $version, $place, $key, $sign) {
            $this->requireOpen($actor, $t);
            $t->requireVersion($version);
            $counted = $t->items->filter(fn (SampleTransferItem $i) => $i->open_container_id !== null && $i->counted_at !== null);
            $counted->isNotEmpty() || throw new ApiException('Scan at least one container first. To send everything back, refuse the transfer.', 409, errorCode: 'nothing_counted');
            $laboratory = $t->toLaboratory()->firstOrFail();
            $storage = $place === null ? null : $this->storage->placeFor($actor, $place, $laboratory->id);
            [$min, $max] = $this->range($laboratory);
            $coolers = $t->temperatures()->get()->keyBy(fn (TemperatureEntry $e) => (string) $e->cooler);

            $this->transfers->each($t, function (SampleContainer $c, SampleTransferItem $i) use ($actor, $t, $key, $laboratory, $storage, $min, $max, $coolers) {
                if ($i->counted_at === null) {
                    if ($i->result === null) {
                        $i->fill(['result' => ItemResult::Missing])->save();
                        $this->ledger->write($actor, $c, Type::Missing, ['sample_transfer_id' => $t->id, 'request_key' => Ledger::key($actor, $key, $c->id)]);
                        $this->transfers->missing($t, $c);
                    }

                    return;
                }
                $temperature = $i->arrival_temperature ?? ($coolers[(string) ($i->cooler ?? $t->cooler)] ?? $coolers[''] ?? null)?->value;
                $i->temperature_ok = $temperature === null || ($min === null && $max === null) ? null : ! self::outside($temperature, $min, $max);
                $i->result === ItemResult::Missing && $i->result = null;
                $this->requireAnswers($i, $c);
                $ends = $this->holding->endsAt($c->sample);
                $number = $i->laboratory_number ?? $this->number($laboratory);
                $i->fill([
                    'holding_minutes_left' => $ends === null ? null : (int) now()->diffInMinutes($ends), 'laboratory_number' => $number, 'laboratory_id' => $laboratory->id,
                    'open_container_id' => null, 'decided_by' => $actor->id, 'decided_at' => now(),
                ])->save();
                $this->ledger->write($actor, $c, $i->result === ItemResult::Rejected ? Type::Rejected : Type::Received, [
                    'sample_transfer_id' => $t->id, 'laboratory_id' => $laboratory->id, 'to_user_id' => $storage === null ? $actor->id : null, 'storage_place_id' => $storage?->id, 'condition' => $i->condition,
                    'temperature' => $temperature, 'note' => $i->reason, 'request_key' => Ledger::key($actor, $key, $c->id),
                ]);
                $this->report($t, $c, $i, $laboratory, $min, $max);
            });
            $t->received_by = $actor->id;
            $this->transfers->settle($t);
            $sign($t, 'receiver');
            $this->transfers->answered($t, $actor);
        }));
    }

    /** Nothing is taken for granted: an unanswered question is asked, and something wrong is not plainly accepted. */
    private function requireAnswers(SampleTransferItem $i, SampleContainer $c): void
    {
        $fail = fn (string $why) => throw new ApiException(Ledger::name($c).": {$why}", 422, ['items' => [Ledger::name($c).": {$why}"]], errorCode: 'receipt_not_ready');
        $questions = ['label_readable', 'amount_enough', 'container_correct', 'preservation_ok'];
        $open = array_filter(['condition', 'seal_state', ...$questions], fn (string $column) => $i->{$column} === null);
        $i->result === null && $fail('choose whether it is accepted.');
        $open !== [] && $fail('not checked yet: '.str_replace('_', ' ', implode(', ', $open)).'.');
        $wrong = $i->condition->isProblem() || ! in_array($i->seal_state, ['intact', 'none'], true) || $i->temperature_ok === false || array_filter($questions, fn (string $column) => $i->{$column} === false) !== [];
        $wrong && $i->result === ItemResult::Accepted && $fail('something is wrong with it, so choose "Accepted with a problem" or "Rejected".');
        $i->result->needsReason() && ! self::filled($i->reason) && $fail('say what is wrong.');
    }

    private function report(SampleTransfer $t, SampleContainer $c, SampleTransferItem $i, Laboratory $laboratory, ?string $min, ?string $max): void
    {
        $i->result === ItemResult::Accepted || $this->ledger->problem($i->result === ItemResult::Rejected ? Kind::Rejected : Kind::Accepted, "{$laboratory->name}: {$i->reason}", "receipt:{$i->id}", $c, $t->id);
        // A broken seal is reported with the condition already.
        in_array($i->seal_state, ['broken', 'missing', 'different'], true) && $i->condition !== CustodyCondition::SealBroken
            && $this->ledger->problem(Kind::BrokenSeal, 'The seal was '.['broken' => 'broken', 'missing' => 'missing', 'different' => 'not the one that was applied: its number is different'][$i->seal_state].' on arrival.', "seal:{$i->id}", $c, $t->id);
        $i->temperature_ok === false && $i->arrival_temperature !== null && $this->ledger->problem(Kind::Temperature, 'It arrived with '.(float) $i->arrival_temperature.' °C. Accepted: '.self::words($min, $max).'.', "item-temperature:{$i->id}", $c, $t->id);
    }

    private function unexpected(User $actor, SampleTransfer $transfer, SampleContainer $c): void
    {
        $project = $c->sample()->withTrashed()->firstOrFail()->project_id;
        $this->ledger->run($actor, $project, function () use ($transfer, $c) {
            $c->load(['sample' => fn ($q) => $q->withTrashed()]);
            $this->ledger->problem(Kind::Unexpected, Ledger::name($c)." was scanned at the receipt of the transfer {$transfer->number}, but it is not in it.", "unexpected:{$transfer->id}:{$c->id}", $c, $c->sample->project_id === $transfer->project_id ? $transfer->id : null);
        });
    }

    /** The number of the laboratory, when it has a format for it. It never replaces the sample ID. */
    private function number(Laboratory $laboratory): ?string
    {
        return $laboratory->sample_number_format === null ? null
            : $this->numbers->next($laboratory->sample_number_format, fn (string $text) => SampleTransferItem::query()->where('laboratory_id', $laboratory->id)->where('laboratory_number', $text)->exists(), "lab {$laboratory->id}: ");
    }

    /** What a laboratory accepts on arrival; its own range before the one of the organization. Nothing is made up. @return array{?string, ?string} */
    public function range(Laboratory $laboratory): array
    {
        if ($laboratory->temperature_min !== null || $laboratory->temperature_max !== null) {
            return [$laboratory->temperature_min, $laboratory->temperature_max];
        }
        $all = $this->settings->all(TenantContext::current()->organization());

        return [$all['arrival_temperature_min'] === null ? null : (string) $all['arrival_temperature_min'], $all['arrival_temperature_max'] === null ? null : (string) $all['arrival_temperature_max']];
    }

    /** NULL: no range is set. */
    public static function outside(mixed $value, ?string $min, ?string $max): ?bool
    {
        return $min === null && $max === null ? null : ($min !== null && (float) $value < (float) $min) || ($max !== null && (float) $value > (float) $max);
    }

    public static function words(?string $min, ?string $max): string
    {
        return match (true) {
            $min !== null && $max !== null => (float) $min.' to '.(float) $max.' °C', $min !== null => 'at least '.(float) $min.' °C', $max !== null => 'at most '.(float) $max.' °C', default => 'Range not set'
        };
    }

    /** Work before the signature. The receipt has started with the first container. @param  Closure(SampleTransfer): bool  $change  Whether something changed */
    private function work(User $actor, SampleTransfer $transfer, Closure $change): void
    {
        $this->requireReceiver($actor, $transfer);
        $this->ledger->run($actor, $transfer->project_id, function () use ($actor, $transfer, $change) {
            $t = SampleTransfer::query()->lockForUpdate()->with('items')->findOrFail($transfer->id);
            $this->requireOpen($actor, $t);
            if (! $change($t)) {
                return;
            }
            $t->state = State::PartlyReceived;
            $t->setAttribute('version', $t->version + 1);
            $t->save();
            $this->ledger->about('transfer', $t->id, $t->version);
        });
    }

    private function requireReceiver(User $actor, SampleTransfer $t): void
    {
        $t->type->toLaboratory() || throw ApiException::conflict('This transfer is accepted by its receiver, without a laboratory receipt.');
        CustodyAccess::for($actor)->receives($t) || CustodyAccess::refuse('Only people of the receiving laboratory can do this.');
    }

    private function requireOpen(User $actor, SampleTransfer $t): void
    {
        $this->requireReceiver($actor, $t);
        $t->isMoving() || throw new ApiException("The transfer {$t->number} is {$t->state->label()}, so its receipt cannot be changed.", 409, errorCode: 'transfer_state');
    }

    private static function filled(?string $text): bool
    {
        return trim((string) $text) !== '';
    }
}

<?php

namespace App\Services\Custody;

use App\Enums\CustodyEventType as Type;
use App\Exceptions\ApiException;
use App\Models\AnalysisUse;
use App\Models\HeavyMetal;
use App\Models\Project;
use App\Models\SampleContainer;
use App\Models\User;
use App\Services\Laboratory\AnalysisSetup;
use App\Services\Projects\ProjectHistory;
use App\Services\Samples\HoldingTimes;
use App\Services\Samples\SampleService;
use App\Support\Custody\Amount;
use Illuminate\Validation\ValidationException;

/** What a laboratory takes from a container: when, by whom, for which metals and how much. The results come in STEP 22. */
class AnalysisUses
{
    public function __construct(private readonly Ledger $ledger, private readonly HoldingTimes $holding, private readonly StorageService $storage, private readonly SampleService $samples, private readonly ProjectHistory $history, private readonly AnalysisSetup $setup) {}

    /** The instrument and the method are optional; what is chosen is checked. @param  list<int>  $metals */
    public function start(User $actor, SampleContainer $container, array $metals, ?string $reason, string $key, ?int $methodVersion = null, ?int $instrument = null): AnalysisUse
    {
        $key = "{$actor->id}:{$key}";

        return $this->ledger->run($actor, $container->sample->project_id, function (Project $project) use ($actor, $container, $metals, $reason, $key, $methodVersion, $instrument) {
            if (($before = AnalysisUse::query()->where('request_key', $key)->first()) !== null) {
                return $before; // sent twice
            }
            $c = $this->mine($actor, $container);
            $warnings = $this->holdingProblems($c, $metals);
            $warnings === [] || self::filled($reason) || throw new ApiException(implode(' ', $warnings).' Say why it is analysed anyway.', 422, ['reason' => $warnings], errorCode: 'needs_reason');
            $with = $this->setup->prepare($actor, $c, $metals, $methodVersion, $instrument);
            $this->ledger->write($actor, $c, Type::AnalysisStarted, ['note' => $reason, 'request_key' => $key]);
            $use = AnalysisUse::query()->create(['project_id' => $project->id, 'sample_container_id' => $c->id, 'laboratory_id' => $c->laboratory_id, 'open_container_id' => $c->id, 'taken_by' => $actor->id, 'taken_at' => now(),
                'metal_ids' => $metals, 'reason' => $warnings === [] ? null : mb_substr($reason.' ('.implode(' ', $warnings).')', 0, 500), 'unit' => $c->unit, 'request_key' => $key, ...$with]);
            $this->setup->done($actor, $use, Ledger::name($c));
            $this->history->add($c->sample, 'analysis_use_started', Ledger::name($c).' taken for analysis: '.HeavyMetal::query()->whereKey($metals)->orderBy('symbol')->pluck('symbol')->implode(', '), null, null, $use->reason);

            return $use;
        });
    }

    /**
     * Back to the shelf, or nothing is left.
     *
     * @param  array{outcome: string, amount?: mixed, unit?: ?string, storage_place_id?: ?int, confirmed?: bool, note?: ?string}  $values
     */
    public function end(User $actor, AnalysisUse $use, array $values, string $key): AnalysisUse
    {
        return $this->ledger->run($actor, $use->project_id, function () use ($actor, $use, $values, $key) {
            $use = AnalysisUse::query()->lockForUpdate()->with('taker')->findOrFail($use->id);
            if ($use->ended_at !== null) {
                Ledger::repeated($actor, $key) || throw new ApiException('This analysis use was ended already.', 409, errorCode: 'analysis_ended');

                return $use;
            }
            $c = $this->ledger->lock([$use->sample_container_id])->first();
            $access = CustodyAccess::for($actor);
            $access->inLaboratory($c->laboratory_id) && $access->access->may('samples.review') || CustodyAccess::refuse('Only people of this laboratory can do this.');
            $use->taken_by === $actor->id || ! CustodyAccess::for($use->taker)->inLaboratory($c->laboratory_id) || throw new ApiException("{$use->taker->name} has this container in analysis and returns it.", 409, errorCode: 'holder_changed');
            $usedUp = $values['outcome'] === 'used_up';
            $left = $c->left();
            $used = isset($values['amount']) ? $this->amount($c, $values['amount'], $values['unit'] ?? null) : ($usedUp ? $left : null);
            $used !== null || $left === null || throw ValidationException::withMessages(['amount' => ['Say how much was used.']]);
            $left !== null && $c->amount_left = $usedUp ? '0.000000' : Amount::minus($left, (string) $used);
            $this->ledger->write($actor, $c, $usedUp ? Type::UsedUp : Type::AnalysisReturned, ['note' => $values['note'] ?? null, 'request_key' => Ledger::key($actor, $key, $c->id)]);
            if (! $usedUp && ($values['storage_place_id'] ?? null) !== null) {
                [$place, $warnings] = $this->storage->admit($actor, $c, (int) $values['storage_place_id'], (bool) ($values['confirmed'] ?? false));
                $this->ledger->write($actor, $c, Type::Stored, ['storage_place_id' => $place->id, 'location' => $place->path, 'note' => $warnings]);
            }
            $use->fill(['amount_used' => $used, 'unit' => $c->unit ?? $values['unit'] ?? null, 'amount_left' => $c->amount_left, 'outcome' => $values['outcome'], 'ended_by' => $actor->id, 'ended_at' => now(), 'open_container_id' => null])->save();
            $this->history->add($c->sample, 'analysis_use_ended', Ledger::name($c).($usedUp ? ' was used up in analysis' : ' returned from analysis'), null, array_filter(['amount_used' => $used === null ? null : Amount::words($used, $use->unit), 'amount_left' => $c->amount_left === null ? null : Amount::words($c->amount_left, $c->unit)]));

            return $use;
        });
    }

    /**
     * Aliquots and digests: containers of their own, with a tracking code and a custody history.
     *
     * @param  list<array<string, mixed>>  $parts  sub_kind, type, amount, unit, purpose, taken and taken_unit from the parent
     * @return list<SampleContainer>
     */
    public function divide(User $actor, SampleContainer $container, array $parts, string $key): array
    {
        return $this->ledger->run($actor, $container->sample->project_id, function () use ($actor, $container, $parts, $key) {
            if (Ledger::repeated($actor, $key)) {
                return SampleContainer::query()->where('parent_id', $container->id)->whereHas('custodyEvents', fn ($q) => $q->whereLike('request_key', "{$actor->id}:{$key}:%"))->orderBy('number')->get()->all();
            }
            $c = $this->mine($actor, $container);
            $c->custody_state->value === 'rejected' && throw ApiException::conflict('This container was rejected, so nothing is taken from it.');
            $c->sub_kind !== null && $c->parent?->parent_id !== null && $c->parent->parent->parent_id !== null && throw ApiException::conflict('Sub-samples can be divided three times at most.');
            $number = $this->samples->nextNumber($c->sample);
            $made = [];
            foreach ($parts as $part) {
                if (isset($part['taken'])) {
                    $used = $this->amount($c, $part['taken'], $part['taken_unit'] ?? null);
                    $c->left() !== null && $c->forceFill(['amount_left' => Amount::minus($c->left(), $used)])->save();
                } elseif ($c->left() !== null) {
                    throw ValidationException::withMessages(['parts' => ['Say how much was taken from the container.']]);
                }
                $new = $c->sample->containers()->create(['type' => $c->type, ...array_filter(array_intersect_key($part, array_flip(['sub_kind', 'type', 'amount', 'unit', 'purpose'])), fn ($v) => $v !== null), 'number' => $number++, 'parent_id' => $c->id, 'condition' => 'good',
                    ...array_intersect_key($c->getAttributes(), array_flip(SampleContainer::PRESERVATION))]);
                $fresh = $this->ledger->lock([$new->id])->first();
                $this->ledger->write($actor, $fresh, Type::SubSampled, ['laboratory_id' => $c->laboratory_id, 'note' => "{$part['sub_kind']} of container {$c->number}".(isset($part['taken']) ? ', '.Amount::words((string) $part['taken'], $part['taken_unit'] ?? $c->unit).' taken' : ''), 'request_key' => Ledger::key($actor, $key, $new->id)]);
                $this->history->add($c->sample, 'sub_sample_created', Ledger::name($fresh)." is a {$part['sub_kind']} of container {$c->number}");
                $made[] = $fresh;
            }
            $this->samples->touch($c->sample);

            return $made;
        });
    }

    /** An accepted container of the own laboratory that nobody else has. */
    private function mine(User $actor, SampleContainer $container): SampleContainer
    {
        $c = $this->ledger->lock([$container->id])->first();
        $access = CustodyAccess::for($actor);
        $c->laboratory_id !== null || throw new ApiException('Only a container that a laboratory has accepted can be used for analysis.', 409, errorCode: 'custody_not_allowed');
        $access->access->may('samples.review') && $access->inLaboratory($c->laboratory_id) || CustodyAccess::refuse('Only people of this laboratory can do this.');
        $c->outside_holder === null || throw new ApiException("{$c->outside_holder} has it.", 409, errorCode: 'holder_changed');
        $c->holder_id === null || $c->holder_id === $actor->id || throw new ApiException("{$c->holder->name} has this container now.", 409, errorCode: 'holder_changed');
        $c->open_transfer_id === null || throw new ApiException("This container is locked in the transfer {$c->openTransfer->number}.", 409, errorCode: 'custody_not_allowed');

        return $c;
    }

    /** In the unit of the container, and not more than what is left. */
    private function amount(SampleContainer $c, mixed $value, ?string $unit): string
    {
        if ($c->unit === null) {
            return (string) $value;
        }
        $amount = Amount::convert((string) $value, $unit ?? $c->unit, $c->unit) ?? throw ValidationException::withMessages(['unit' => ["{$unit} cannot be converted to {$c->unit}."]]);
        $c->left() === null || Amount::isAtMost($amount, $c->left()) || throw ValidationException::withMessages(['amount' => ['Only '.Amount::words($c->left(), $c->unit).' are left.']]);

        return $amount;
    }

    /** @param  list<int>  $metals  @return list<string> */
    public function holdingProblems(SampleContainer $c, array $metals): array
    {
        $problems = [];
        foreach (HeavyMetal::query()->whereKey($metals)->orderBy('symbol')->get(HeavyMetal::BRIEF) as $metal) {
            $ends = $this->holding->endsFor($c->sample, $metal);
            $problems[] = match (true) {
                $ends === null => "The holding time of {$metal->name} is not set.",
                $ends->isPast() => "The holding time of {$metal->name} ended on ".$ends->copy()->setTimezone($c->sample->collected_timezone ?? 'UTC')->format('Y-m-d H:i').'.', default => null,
            };
        }

        return array_values(array_filter($problems));
    }

    private static function filled(?string $text): bool
    {
        return trim((string) $text) !== '';
    }
}

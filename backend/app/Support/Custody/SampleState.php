<?php

namespace App\Support\Custody;

use App\Enums\CustodyState;
use App\Enums\SampleStatus;
use App\Models\Sample;
use App\Models\SampleContainer;
use Illuminate\Support\Collection;

/**
 * The status of a sample, worked out from all of its containers: the one table that says it.
 * Containers that nobody uses any more only count when no other one is left.
 */
final class SampleState
{
    /** Word of one container => how the summary says it, in the order of the summary. */
    private const WORDS = [
        'analysis' => 'in analysis', 'received' => 'received', 'moving' => 'on the way to a laboratory', 'stored' => 'in storage', 'returned' => 'returned', 'team' => 'with the team',
        'rejected' => 'rejected', 'used' => 'used up', 'lost' => 'lost', 'disposed' => 'disposed of',
    ];

    /** @param  Collection<int, SampleContainer>  $containers  With openTransfer  @return Collection<int, string> */
    private static function words(Sample $sample, Collection $containers): Collection
    {
        return $containers->map(fn (SampleContainer $c) => match (true) {
            $c->custody_state === CustodyState::Rejected && ! $c->openTransfer?->type?->toLaboratory() => 'rejected',
            $c->custody_state === CustodyState::UsedUp => 'used', $c->custody_state === CustodyState::Lost => 'lost', $c->custody_state === CustodyState::Disposed => 'disposed',
            $c->open_transfer_id !== null && (bool) $c->openTransfer?->type?->toLaboratory() => 'moving',
            $c->custody_state === CustodyState::InAnalysis => 'analysis',
            $c->laboratory_id !== null => 'received',
            $c->custody_state === CustodyState::Stored, $c->custody_state === null && $sample->status === SampleStatus::Stored => 'stored',
            $c->was_sent => 'returned',
            default => 'team',
        });
    }

    /** NULL: no container has a custody event, so they say nothing. @param  Collection<int, SampleContainer>  $containers */
    public static function of(Sample $sample, Collection $containers): ?SampleStatus
    {
        if ($containers->whereNotNull('custody_state')->isEmpty()) {
            return null;
        }
        $has = self::words($sample, $containers)->countBy();

        return match (true) {
            isset($has['team']) => SampleStatus::Collected,
            isset($has['stored']), isset($has['returned']) => SampleStatus::Stored,
            isset($has['moving']) => SampleStatus::Sent,
            isset($has['analysis']) => SampleStatus::InAnalysis,
            isset($has['received']) => SampleStatus::Received,
            isset($has['rejected']) => SampleStatus::Rejected,
            isset($has['disposed']) => SampleStatus::Disposed,
            // Completed comes with the results.
            isset($has['used']) => SampleStatus::InAnalysis,
            default => SampleStatus::Lost,
        };
    }

    /** "2 of 3 received, 1 rejected"; NULL without containers. @param  Collection<int, SampleContainer>  $containers */
    public static function summary(Sample $sample, Collection $containers): ?string
    {
        $has = self::words($sample, $containers)->countBy();
        $parts = array_map(fn (string $word) => [$has[$word], self::WORDS[$word]], array_values(array_filter(array_keys(self::WORDS), fn (string $word) => isset($has[$word]))));

        return $parts === [] ? null : implode(', ', array_map(fn (array $part, int $i) => $i === 0 ? "{$part[0]} of {$containers->count()} {$part[1]}" : "{$part[0]} {$part[1]}", $parts, array_keys($parts)));
    }
}

<?php

namespace Tests\Unit\Custody;

use App\Enums\CustodyEventType as Type;
use App\Enums\CustodyState as State;
use App\Support\Custody\CustodyChain;
use App\Support\Custody\CustodyRules;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/** The table of CUSTODY.md, written out once more: every event in every state, free and in a sent transfer. */
class CustodyRulesTest extends TestCase
{
    private const FREE = ['held', 'stored', 'received', 'rejected'];

    /** Event => states it may follow when the container is free. "-": no event yet. */
    private const ALLOWED = [
        'collected' => ['-'], 'sub_sampled' => ['-'],
        'taken' => ['-', ...self::FREE], 'moved' => ['-', ...self::FREE], 'stored' => ['-', ...self::FREE],
        'checked' => ['-', ...self::FREE, 'in_analysis'], 'sealed' => ['-', ...self::FREE, 'in_analysis'],
        'sent' => self::FREE, 'picked_up' => [], 'accepted' => [], 'refused' => [], 'cancelled' => [], 'missing' => [], 'received' => [], 'rejected' => [],
        'analysis_started' => ['received'], 'analysis_returned' => ['in_analysis'], 'used_up' => ['in_analysis'],
        'hold_set' => ['-', ...self::FREE, 'in_analysis', 'used_up'], 'hold_released' => ['-', ...self::FREE, 'in_analysis', 'used_up'],
        'lost' => ['-', ...self::FREE, 'in_analysis'], 'disposed' => [...self::FREE, 'used_up'],
    ];

    /** While it is locked in a sent transfer only these, in each of the free states. */
    private const LOCKED = ['picked_up', 'accepted', 'refused', 'cancelled', 'missing', 'received', 'rejected', 'lost'];

    /** @return iterable<string, array{Type}> */
    public static function events(): iterable
    {
        foreach (Type::cases() as $type) {
            yield $type->value => [$type];
        }
    }

    #[DataProvider('events')]
    public function test_every_allowed_event_works_and_every_other_one_is_refused(Type $type): void
    {
        foreach ([null, ...State::cases()] as $state) {
            $name = $state?->value ?? '-';
            $now = [...CustodyRules::START, 'custody_state' => $state?->value];
            $why = CustodyRules::refuse($type, $now);
            $this->assertSame(in_array($name, self::ALLOWED[$type->value], true), $why === null, "{$type->value} after {$name}: {$why}");
            $why = CustodyRules::refuse($type, [...$now, 'open_transfer_id' => 5], 'TR-1');
            $this->assertSame(in_array($type->value, self::LOCKED, true) && in_array($name, [...self::FREE, ...($type === Type::Lost ? ['-', 'in_analysis'] : [])], true), $why === null, "{$type->value} after {$name} in a transfer: {$why}");
            $why === null || $this->assertMatchesRegularExpression('/^["A-Z].+\.$/', $why);
        }
    }

    /** @param  array<string, mixed>  $more  @return array<string, mixed> */
    private static function event(int $id, string $type, array $more = []): array
    {
        return ['id' => $id, 'sequence' => $id, 'type' => $type, 'user_id' => 1, 'occurred_at' => sprintf('2026-06-15 10:%02d:00', $id), 'corrects_id' => null, 'did_not_happen' => false, 'is_late' => false, 'location' => null, 'condition' => null, ...$more];
    }

    /** @param  list<array<string, mixed>>  $events  @return list<mixed> state, person, place, outside, laboratory, open transfer */
    private static function now(array $events): array
    {
        $now = CustodyRules::replay($events);

        return [$now['custody_state'], $now['holder_id'], $now['storage_place_id'], $now['outside_holder'], $now['laboratory_id'], $now['open_transfer_id']];
    }

    public function test_the_holder_changes_only_when_the_receiver_accepts(): void
    {
        $all = [
            self::event(1, 'collected', ['to_user_id' => 7]), self::event(2, 'sent', ['sample_transfer_id' => 9]), self::event(3, 'picked_up', ['outside_holder' => 'Courier']),
            self::event(4, 'received', ['user_id' => 3, 'to_user_id' => 3, 'laboratory_id' => 4]), self::event(5, 'stored', ['user_id' => 3, 'storage_place_id' => 8]), self::event(6, 'analysis_started', ['user_id' => 3]),
            self::event(7, 'analysis_returned', ['user_id' => 3]), self::event(8, 'disposed', ['user_id' => 3]),
        ];
        $expected = [
            ['held', 7, null, null, null, null], ['held', 7, null, null, null, 9], ['held', null, null, 'Courier', null, 9], ['received', 3, null, null, 4, null],
            ['received', null, 8, null, 4, null], ['in_analysis', 3, null, null, 4, null], ['received', 3, null, null, 4, null], ['disposed', null, null, null, 4, null],
        ];
        foreach ($expected as $i => $state) {
            $this->assertSame($state, self::now(array_slice($all, 0, $i + 1)), $all[$i]['type']);
        }
    }

    public function test_late_entries_change_nothing_and_corrections_take_the_place_of_the_wrong_one(): void
    {
        $all = [self::event(1, 'collected', ['to_user_id' => 7]), self::event(2, 'stored', ['user_id' => 7, 'location' => 'Box 1']), self::event(3, 'taken', ['user_id' => 2, 'is_late' => true])];
        $this->assertSame(['stored', 7, null, null, null, null], self::now($all));
        $all[] = self::event(4, 'stored', ['corrects_id' => 2, 'location' => 'Box 2']);
        $this->assertSame('Box 2', CustodyRules::replay($all)['last_location']);
        $all[] = self::event(5, 'stored', ['corrects_id' => 2, 'did_not_happen' => true]);
        $this->assertSame(['held', 7, null, null, null, null], self::now($all));
        $this->assertNull(CustodyRules::replay($all)['last_location']);
    }

    public function test_the_format_of_the_fingerprint_never_changes(): void
    {
        $row = ['sequence' => 2, 'previous_fingerprint' => str_repeat('a', 64), 'organization_id' => 1, 'project_id' => '2', 'sample_id' => 3, 'sample_container_id' => 4, 'type' => 'taken', 'user_id' => 5, 'occurred_at' => '2026-06-15 10:00:00', 'created_at' => '2026-06-15 10:00:01',
            'latitude' => 23.7, 'temperature' => '4.5', 'location' => 'ঢাকা/Lab "1"', 'did_not_happen' => 0, 'is_late' => false];
        $text = "metalindex-custody/1\n".'[2,"'.str_repeat('a', 64).'",1,2,3,4,"taken",5,"2026-06-15 10:00:00",null,"2026-06-15 10:00:01",null,null,null,null,null,null,null,null,"ঢাকা/Lab \"1\"","23.7000000",null,null,null,"4.50",null,null,null,null,false,false,null]';
        $this->assertSame($text, CustodyChain::text($row));
        $this->assertSame(hash('sha256', $text), CustodyChain::fingerprint($row));
    }

    public function test_the_first_entry_that_does_not_match_is_found(): void
    {
        $rows = [];
        $previous = null;
        foreach (range(1, 4) as $i) {
            $row = [...self::event($i, 'checked'), 'previous_fingerprint' => $previous];
            $rows[] = [...$row, 'fingerprint' => $previous = CustodyChain::fingerprint($row)];
        }
        $this->assertNull(CustodyChain::firstMismatch($rows, 4, $previous));
        $this->assertNull(CustodyChain::firstMismatch([], 0, null));
        $changed = $rows;
        $changed[1]['location'] = 'Elsewhere';
        $this->assertSame([2, 'Its content was changed after it was written down.'], [CustodyChain::firstMismatch($changed, 4, $previous)['event_id'], CustodyChain::firstMismatch($changed, 4, $previous)['why']]);
        // Written again with a fingerprint that fits: the next entry does not follow any more.
        $changed[1]['fingerprint'] = CustodyChain::fingerprint($changed[1]);
        $this->assertSame(3, CustodyChain::firstMismatch($changed, 4, $previous)['event_id']);
        $this->assertSame(3, CustodyChain::firstMismatch([$rows[0], $rows[2], $rows[3]], 4, $previous)['event_id']);
        $this->assertNull(CustodyChain::firstMismatch(array_slice($rows, 0, 3), 4, $previous)['event_id']);
    }
}

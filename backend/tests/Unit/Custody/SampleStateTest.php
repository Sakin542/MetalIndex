<?php

namespace Tests\Unit\Custody;

use App\Models\Sample;
use App\Models\SampleContainer;
use App\Models\SampleTransfer;
use App\Support\Custody\SampleState;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

/** The sample status table of CUSTODY.md. */
class SampleStateTest extends TestCase
{
    /** One container in a word. */
    private static function container(string $word): SampleContainer
    {
        $row = match ($word) {
            'team' => ['custody_state' => 'held'], 'stored' => ['custody_state' => 'stored'], 'returned' => ['custody_state' => 'held', 'was_sent' => true], 'new' => [],
            'moving' => ['custody_state' => 'held', 'open_transfer_id' => 1], 'handover' => ['custody_state' => 'held', 'open_transfer_id' => 2],
            'received' => ['custody_state' => 'received', 'laboratory_id' => 1, 'was_sent' => true], 'analysis' => ['custody_state' => 'in_analysis', 'laboratory_id' => 1, 'was_sent' => true],
            'rejected' => ['custody_state' => 'rejected', 'laboratory_id' => 1, 'was_sent' => true], default => ['custody_state' => $word, 'was_sent' => true],
        };
        $container = (new SampleContainer)->forceFill(['custody_state' => null, 'was_sent' => false, 'open_transfer_id' => null, 'laboratory_id' => null, ...$row]);

        return $container->setRelation('openTransfer', $container->open_transfer_id === null ? null : (new SampleTransfer)->forceFill(['type' => $container->open_transfer_id === 1 ? 'laboratory' : 'person']));
    }

    /** @return iterable<string, array{list<string>, ?string, string}> containers, status, summary */
    public static function cases(): iterable
    {
        yield 'no event yet' => [['new', 'new'], null, '2 of 2 with the team'];
        yield 'one is still with the team' => [['team', 'received', 'analysis'], 'collected', '1 of 3 in analysis, 1 received, 1 with the team'];
        yield 'from person to person' => [['handover'], 'collected', '1 of 1 with the team'];
        yield 'in storage' => [['stored', 'stored', 'moving'], 'stored', '1 of 3 on the way to a laboratory, 2 in storage'];
        yield 'returned' => [['returned', 'received'], 'stored', '1 of 2 received, 1 returned'];
        yield 'on the way' => [['moving', 'received', 'rejected'], 'sent_to_laboratory', '1 of 3 received, 1 on the way to a laboratory, 1 rejected'];
        yield 'in analysis' => [['analysis', 'received'], 'in_analysis', '1 of 2 in analysis, 1 received'];
        yield 'received' => [['received', 'received'], 'received', '2 of 2 received'];
        yield 'some rejected' => [['received', 'received', 'rejected'], 'received', '2 of 3 received, 1 rejected'];
        yield 'all rejected' => [['rejected', 'rejected'], 'rejected', '2 of 2 rejected'];
        yield 'rejected and disposed' => [['rejected', 'disposed'], 'rejected', '1 of 2 rejected, 1 disposed of'];
        yield 'used up' => [['used_up', 'used_up'], 'in_analysis', '2 of 2 used up'];
        yield 'one disposed, others in use' => [['disposed', 'received'], 'received', '1 of 2 received, 1 disposed of'];
        yield 'disposed' => [['disposed', 'used_up', 'lost'], 'disposed', '1 of 3 used up, 1 lost, 1 disposed of'];
        yield 'one lost' => [['lost', 'team'], 'collected', '1 of 2 with the team, 1 lost'];
        yield 'lost' => [['lost', 'lost'], 'lost', '2 of 2 lost'];
    }

    #[DataProvider('cases')]
    public function test_the_status_follows_from_all_containers(array $words, ?string $status, string $summary): void
    {
        $sample = (new Sample)->forceFill(['status' => 'collected']);
        foreach ([$words, array_reverse($words)] as $order) {
            $containers = collect($order)->map(self::container(...));
            $this->assertSame($status, SampleState::of($sample, $containers)?->value);
            $this->assertSame($summary, SampleState::summary($sample, $containers));
        }
    }
}

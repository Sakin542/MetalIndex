<?php

namespace Tests\Unit\Sampling;

use App\Exceptions\ApiException;
use App\Support\Sampling\Recurrence;
use PHPUnit\Framework\TestCase;

class RecurrenceTest extends TestCase
{
    private const SEASONS = [
        ['name' => 'Pre-monsoon', 'from' => '03-01', 'to' => '05-31'], ['name' => 'Monsoon', 'from' => '06-01', 'to' => '09-30'], ['name' => 'Post-monsoon', 'from' => '10-01', 'to' => '02-28'],
    ];

    public function test_the_end_of_a_month_and_leap_years(): void
    {
        $this->assertSame(['2027-12-31', '2028-01-31', '2028-02-29', '2028-03-31', '2028-04-30'], Recurrence::dates('2027-12-31', 'monthly', count: 5));
        $this->assertSame(['2027-01-31', '2027-02-28', '2027-03-31'], Recurrence::dates('2027-01-31', 'monthly', count: 3));
        $this->assertSame(['2027-11-30', '2028-02-29', '2028-05-30'], Recurrence::dates('2027-11-30', 'quarterly', count: 3));
        $this->assertSame(['2028-02-25', '2028-03-03', '2028-03-10'], Recurrence::dates('2028-02-25', 'weekly', count: 3));
        $this->assertSame(['2027-02-25'], Recurrence::dates('2027-02-25', 'once'));
    }

    public function test_it_stops_at_the_last_date_and_that_day_counts(): void
    {
        $this->assertSame(['2026-01-05', '2026-01-12', '2026-01-19'], Recurrence::dates('2026-01-05', 'weekly', until: '2026-01-19'));
        $this->assertSame(['2026-01-05', '2026-01-12'], Recurrence::dates('2026-01-05', 'weekly', until: '2026-01-18'));
    }

    public function test_seasons_repeat_with_the_same_distance_from_their_first_day(): void
    {
        $this->assertSame(['2026-03-10', '2026-06-10', '2026-10-10', '2027-03-10'], Recurrence::dates('2026-03-10', 'seasonal', count: 4, seasons: self::SEASONS));
        // A season over the turn of the year: 10 January is day 101 of it, and the next seasons are shorter or longer.
        $this->assertSame(['2027-01-10', '2027-05-31', '2027-09-10', '2028-01-10'], Recurrence::dates('2027-01-10', 'seasonal', count: 4, seasons: self::SEASONS));
        $this->assertSame('Post-monsoon', Recurrence::seasonOf('2027-01-10', self::SEASONS));
        $this->assertNull(Recurrence::seasonOf('2027-07-10', [self::SEASONS[0]]));
    }

    public function test_a_first_visit_outside_every_season_and_endless_series_are_refused(): void
    {
        foreach ([
            fn () => Recurrence::dates('2026-07-01', 'seasonal', count: 2, seasons: [self::SEASONS[0]]),
            fn () => Recurrence::dates('2026-07-01', 'weekly'),
            fn () => Recurrence::dates('2026-01-01', 'weekly', until: '2099-01-01'),
        ] as $call) {
            try {
                $call();
                $this->fail();
            } catch (ApiException $e) {
                $this->assertSame(422, $e->status());
            }
        }
    }
}

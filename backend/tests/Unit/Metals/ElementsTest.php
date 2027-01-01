<?php

namespace Tests\Unit\Metals;

use App\Support\Metals\CasNumber;
use App\Support\Metals\PeriodicTable;
use App\Support\Metals\StandardMetals;
use PHPUnit\Framework\TestCase;

class ElementsTest extends TestCase
{
    public function test_all_118_elements_are_there_once(): void
    {
        $all = PeriodicTable::all();
        $this->assertSame([118, 118, 118, range(1, 118)], [count($all), count(array_unique(array_column($all, 'symbol'))), count(array_unique(array_column($all, 'name'))), array_column($all, 'number')]);
        $this->assertSame([51, 34, 81, 23, 92, null, null], array_map(PeriodicTable::number(...), ['Sb', 'Se', 'Tl', 'V', 'U', 'Xx', 'CrVI']));
    }

    public function test_the_check_digit_of_a_cas_number_counts(): void
    {
        foreach (StandardMetals::all() as $metal) {
            $this->assertTrue(CasNumber::isValid(array_column($metal['values'], 'value', 'field')['cas_number']), $metal['symbol']);
        }
        foreach (['7440-36-1', '7440-63-0', '7440360', '7440-36', 'x', '', "7440-36-0\n", '18540-29-8'] as $wrong) {
            $this->assertFalse(CasNumber::isValid($wrong), $wrong);
        }
    }
}

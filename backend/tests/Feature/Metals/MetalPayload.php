<?php

namespace Tests\Feature\Metals;

/** What a person sends for a metal. Antimony: its CAS number and weight are the real ones; the sources are made up for the tests. */
trait MetalPayload
{
    protected const SOURCE = ['source_name' => 'Test source', 'source_url' => 'https://example.test/antimony', 'source_version' => '2024'];

    /** @param  array<string, mixed>  $values  @return array<string, mixed> */
    protected static function antimony(array $values = []): array
    {
        return [
            'symbol' => 'Sb', 'name' => 'Antimony', 'name_bn' => 'অ্যান্টিমনি', 'type' => 'metalloid', 'atomic_number' => 51,
            'default_units' => ['groundwater' => ['unit' => 'ug/L', 'basis' => null], 'soil' => ['unit' => 'mg/kg', 'basis' => 'dry']],
            'values' => [self::value('cas_number', '7440-36-0'), self::value('atomic_weight', '121.76')], 'reason' => 'We measure it in the river', ...$values,
        ];
    }

    /** A form of a metal. @param  array<string, mixed>  $values  @return array<string, mixed> */
    protected static function form(int $parent, array $values = []): array
    {
        return array_diff_key(self::antimony(['symbol' => 'AsIII', 'name' => 'Arsenic III (arsenite)', 'name_bn' => null, 'parent_id' => $parent, 'values' => [], ...$values]), ['atomic_number' => 0]);
    }

    /** @param  array<string, mixed>  $more  @return array<string, mixed> */
    protected static function value(string $field, string $value, array $more = []): array
    {
        return ['field' => $field, 'value' => $value, ...self::SOURCE, ...$more];
    }
}

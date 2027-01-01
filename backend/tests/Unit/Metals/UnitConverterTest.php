<?php

namespace Tests\Unit\Metals;

use App\Services\Units\UnitConverter;
use App\Services\Units\UnitRefused;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

class UnitConverterTest extends TestCase
{
    /** @return list<array{string, string, string, string, 4?: string|null, 5?: string|null}> */
    public static function known(): array
    {
        return [
            ['0.05', 'mg/L', 'ug/L', '50'], ['10', 'ug/L', 'mg/L', '0.01'], ['1', 'ng/L', 'mg/L', '0.000001'], ['1', 'mg/L', 'ng/L', '1000000'], ['0', 'mg/L', 'ng/L', '0'],
            // Would be 0.30000000000000004 or 2.9999999999999997 with floats.
            ['0.3', 'mg/L', 'ug/L', '300'], ['0.003', 'ug/L', 'ng/L', '3'], ['0.000000000000000001', 'ng/L', 'mg/L', '0.000000000000000000000001'], ['99999999999999999999.9', 'mg/L', 'ug/L', '99999999999999999999900'],
            ['12.5', 'mg/kg', 'ug/kg', '12500', 'dry', null], ['12.5', 'ug/kg', 'mg/kg', '0.0125', 'wet', null], ['7', 'ug/g', 'mg/kg', '7', 'dry', null],
            // Lead 207.2 g/mol: 207.2 mg/L is 1 mmol/L.
            ['207.2', 'mg/L', 'umol/L', '1000', null, '207.2'], ['1', 'umol/L', 'ug/L', '207.2', null, '207.2'], ['10', 'ug/L', 'umol/L', '0.1334721443634713', null, '74.922'],
        ];
    }

    #[DataProvider('known')]
    public function test_known_answers(string $value, string $from, string $to, string $answer, ?string $basis = null, ?string $mass = null): void
    {
        $this->assertSame($answer, UnitConverter::convert($value, $from, $to, $basis, $basis, $mass));
    }

    /** @return array<string, array{0: string, 1: string, 2: string, 3?: string|null, 4?: string|null, 5?: string|null, 6?: string}> */
    public static function forbidden(): array
    {
        return [
            'water to soil' => ['unit_media_mismatch', 'mg/L', 'mg/kg', null, 'dry'], 'soil to water' => ['unit_media_mismatch', 'ug/kg', 'ug/L', 'dry', null], 'soil to micromoles' => ['unit_media_mismatch', 'mg/kg', 'umol/L', 'dry', null, '207.2'],
            'dry to wet' => ['unit_basis_mismatch', 'mg/kg', 'mg/kg', 'dry', 'wet'], 'wet to dry' => ['unit_basis_mismatch', 'mg/kg', 'ug/kg', 'wet', 'dry'], 'not recorded to dry' => ['unit_basis_mismatch', 'mg/kg', 'ug/kg', null, 'dry'],
            'no molar mass' => ['unit_molar_mass_missing', 'mg/L', 'umol/L'], 'molar mass zero' => ['unit_molar_mass_missing', 'umol/L', 'mg/L', null, null, '0'],
            'ppm' => ['unit_unknown', 'ppm', 'mg/L'], 'ppb' => ['unit_unknown', 'ug/kg', 'ppb', 'dry', 'dry'], 'unknown' => ['unit_unknown', 'mg/L', 'kg'], 'no number' => ['unit_value_invalid', 'mg/L', 'ug/L', null, null, null, 'abc'],
        ];
    }

    #[DataProvider('forbidden')]
    public function test_what_would_be_wrong_is_refused(string $code, string $from, string $to, ?string $basis = null, ?string $toBasis = null, ?string $mass = null, string $value = '1'): void
    {
        $this->assertNull(UnitConverter::tryConvert($value, $from, $to, $basis, $toBasis, $mass));
        try {
            UnitConverter::convert($value, $from, $to, $basis, $toBasis, $mass);
            $this->fail('Was converted.');
        } catch (UnitRefused $e) {
            $this->assertSame($code, $e->errorCode());
        }
    }

    public function test_there_and_back_loses_nothing_that_matters(): void
    {
        foreach (['0.0000001', '0.123456789', '3', '98765.4321'] as $value) {
            $this->assertSame($value, UnitConverter::convert(UnitConverter::convert($value, 'mg/L', 'ng/L'), 'ng/L', 'mg/L'));
            $back = UnitConverter::convert(UnitConverter::convert($value, 'mg/L', 'umol/L', molarMass: '51.996'), 'umol/L', 'mg/L', molarMass: '51.996');
            $this->assertEqualsWithDelta((float) $value, (float) $back, (float) $value * 1e-13);
        }
    }
}

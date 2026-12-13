<?php

namespace Tests\Unit\Validation;

use App\Support\CommonRules;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Validator;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

/**
 * The reusable rule sets that Form Requests in this and later steps share.
 */
class CommonRulesTest extends TestCase
{
    private function passes(array $rules, mixed $value): bool
    {
        return Validator::make(['field' => $value], ['field' => $rules])->passes();
    }

    public static function latitudes(): array
    {
        return [
            'equator' => [0, true], 'dhaka' => [23.8103, true], 'south pole' => [-90, true],
            'string number' => ['45.5', true], 'too far north' => [90.0001, false],
            'too far south' => [-91, false], 'text' => ['north', false],
        ];
    }

    #[DataProvider('latitudes')]
    public function test_latitude(mixed $value, bool $valid): void
    {
        $this->assertSame($valid, $this->passes(CommonRules::latitude(), $value));
    }

    public static function longitudes(): array
    {
        return [
            'greenwich' => [0, true], 'dhaka' => [90.4125, true], 'date line' => [-180, true],
            'too far east' => [180.5, false], 'text' => ['east', false],
        ];
    }

    #[DataProvider('longitudes')]
    public function test_longitude(mixed $value, bool $valid): void
    {
        $this->assertSame($valid, $this->passes(CommonRules::longitude(), $value));
    }

    public static function concentrations(): array
    {
        return [
            'integer' => [20, true], 'decimal' => [0.003, true], 'string' => ['0.000001', true],
            'trailing zeros' => ['1.50000000', true], 'zero' => [0, true],
            'negative' => [-0.1, false], 'too many decimals' => ['0.0000001', false],
            'scientific' => ['1e-3', false], 'too large' => [1_000_001, false],
            'text' => ['high', false], 'boolean' => [true, false],
        ];
    }

    #[DataProvider('concentrations')]
    public function test_concentration(mixed $value, bool $valid): void
    {
        $this->assertSame($valid, $this->passes(CommonRules::concentration(), $value));
    }

    public function test_concentration_can_require_a_positive_value(): void
    {
        $this->assertFalse($this->passes(CommonRules::concentration(allowZero: false), 0));
        $this->assertTrue($this->passes(CommonRules::concentration(allowZero: false), 0.001));
    }

    public function test_concentration_unit(): void
    {
        foreach (['mg/L', 'ug/L', 'mg/kg', 'ug/g'] as $unit) {
            $this->assertTrue($this->passes(CommonRules::concentrationUnit(), $unit), $unit);
        }

        // (Empty values are rejected by 'required', not by this rule set.)
        foreach (['ppm', 'MG/L', 'g', 'mg / L'] as $unit) {
            $this->assertFalse($this->passes(CommonRules::concentrationUnit(), $unit), $unit);
        }
    }

    public function test_email(): void
    {
        $this->assertTrue($this->passes(CommonRules::email(), 'analyst@lab.example.org'));
        $this->assertFalse($this->passes(CommonRules::email(), 'not-an-email'));
        $this->assertFalse($this->passes(CommonRules::email(), 'two@@example.org'));
    }

    public function test_password_strength(): void
    {
        $this->assertTrue($this->passes(CommonRules::password(), 'Correct-Horse-7-Battery'));

        foreach (['short1!A', 'alllowercase-123!', 'NoNumbersHere!!', 'NoSymbols12345'] as $weak) {
            $this->assertFalse($this->passes(CommonRules::password(), $weak), $weak);
        }
    }

    public function test_past_date(): void
    {
        $this->assertTrue($this->passes(CommonRules::pastDate(), now()->toDateString()));
        $this->assertTrue($this->passes(CommonRules::pastDate(), '2020-02-29'));
        $this->assertFalse($this->passes(CommonRules::pastDate(), now()->addDay()->toDateString()));
        $this->assertFalse($this->passes(CommonRules::pastDate(), '2021-02-30'));
        $this->assertFalse($this->passes(CommonRules::pastDate(), '29/02/2020'));
    }

    public function test_dataset_file_type_and_size(): void
    {
        config(['metalindex.uploads.max_kb' => 100]);

        $this->assertTrue($this->passes(CommonRules::datasetFile(), UploadedFile::fake()->create('samples.csv', 10, 'text/csv')));
        $this->assertTrue($this->passes(CommonRules::datasetFile(), UploadedFile::fake()->create('samples.xlsx', 10)));
        $this->assertFalse($this->passes(CommonRules::datasetFile(), UploadedFile::fake()->create('samples.csv', 101, 'text/csv')));
        $this->assertFalse($this->passes(CommonRules::datasetFile(), UploadedFile::fake()->create('script.php', 1)));
        $this->assertFalse($this->passes(CommonRules::datasetFile(), UploadedFile::fake()->create('virus.exe', 1)));
        $this->assertFalse($this->passes(CommonRules::datasetFile(), 'not a file'));
    }
}

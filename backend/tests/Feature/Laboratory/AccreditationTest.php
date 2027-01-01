<?php

namespace Tests\Feature\Laboratory;

use App\Models\Accreditation;
use App\Models\AccreditationScopeLine;
use App\Models\Laboratory;
use Illuminate\Support\Carbon;

/** Certificates, their scope, and what people found on the official pages. */
class AccreditationTest extends LaboratoryTestCase
{
    /** @var array<string, mixed> */
    private array $method;

    private int $published;

    protected function setUp(): void
    {
        parent::setUp();
        $this->published = $this->catalogue('EPA 200.8');
        $this->method = $this->approvedMethod(['Pb', 'Cd'], ['analytical_method_id' => $this->published, 'sample_types' => ['groundwater', 'surface_water']]);
    }

    /** With one line: lead in groundwater by EPA 200.8. @param  array<string, mixed>  $values */
    private function certificate(array $values = [], array $line = []): int
    {
        $body = $this->by($this->quality)->ask('POST', '/accreditation-bodies', ['name' => 'Example Board '.Accreditation::query()->count(), 'country' => 'BD', 'source_url' => 'https://board.example.test'])->assertCreated()->json('data.id');
        $id = $this->act('POST', $this->lab('/accreditations'), ['accreditation_body_id' => $body, 'standard' => 'ISO/IEC 17025:2017', 'certificate_number' => 'C-1', 'issued_on' => '2025-01-01', 'expires_on' => '2027-06-30', 'marks' => 'ILAC MRA', ...$values])->assertCreated()->json('data.id');
        $this->ask('POST', "/accreditations/{$id}/scope-lines", ['heavy_metal_id' => $this->id('Pb'), 'sample_type' => 'groundwater', 'analytical_method_id' => $this->published, 'wording' => 'Lead in water', ...$line])->assertCreated();

        return $id;
    }

    /** @param  array<string, mixed>  $values */
    private function check(int $id, string $result, string $day = '2026-06-10', array $values = [], ?string $key = null)
    {
        return $this->by($this->quality)->act('POST', "/accreditations/{$id}/checks", ['checked_on' => $day, 'result' => $result, 'url' => 'https://board.example.test/c-1', ...$values], $key);
    }

    private function answer(string $metal = 'Pb', string $type = 'groundwater', string $day = '2026-06-14'): string
    {
        return $this->ask('GET', "/capabilities?metal_id={$this->id($metal)}&sample_type={$type}&date={$day}")->assertOk()->json('data.0.methods.0.accreditation.state');
    }

    public function test_a_test_is_accredited_only_when_one_line_fits_in_everything(): void
    {
        $this->assertSame('not_checked', $this->answer()); // nobody entered a certificate
        $id = $this->certificate();
        $this->assertSame('not_checked', $this->answer()); // entered, and nobody looked
        $this->check($id, 'valid')->assertCreated()->assertJsonPath('data.state', 'valid')->assertJsonPath('data.checks.0.checked_by', $this->quality->name);
        $this->assertSame('accredited', $this->answer());
        $this->assertSame('not_in_scope', $this->answer('Cd'));
        $this->assertSame('not_in_scope', $this->answer('Pb', 'surface_water'));
        $this->assertSame('not_in_scope', $this->answer(day: '2027-07-01')); // expired on that day
        $this->assertSame('accredited', $this->answer(day: '2027-06-30'));
        $this->assertSame('not_checked', $this->answer(day: '2024-12-31')); // before it was issued
    }

    public function test_a_line_for_another_method_does_not_count(): void
    {
        $id = $this->certificate(line: ['analytical_method_id' => $this->catalogue('EPA 200.9')]);
        $this->check($id, 'valid');
        $this->assertSame('not_in_scope', $this->answer());
        $this->ask('POST', "/accreditations/{$id}/scope-lines", ['heavy_metal_id' => $this->id('Pb'), 'sample_type' => 'groundwater', 'laboratory_method_id' => $this->method['id']])->assertCreated();
        $this->assertSame('accredited', $this->answer());
        $this->ask('POST', "/accreditations/{$id}/scope-lines", ['heavy_metal_id' => $this->id('Pb'), 'sample_type' => 'groundwater'])->assertUnprocessable();
    }

    public function test_a_suspension_counts_from_its_day_and_older_tests_keep_their_answer(): void
    {
        $id = $this->certificate();
        $this->check($id, 'valid', '2026-03-01');
        $this->check($id, 'suspended', '2026-06-14', ['effective_on' => '2026-06-01'])->assertJsonPath('data.state', 'suspended');
        $this->assertSame(['accredited', 'not_in_scope'], [$this->answer(day: '2026-05-31'), $this->answer(day: '2026-06-01')]);
        $this->check($id, 'valid', '2026-06-20')->assertUnprocessable(); // has not come yet
        $line = AccreditationScopeLine::query()->value('id');
        $this->ask('POST', "/accreditations/{$id}/scope-lines/{$line}/end", ['until_on' => '2026-04-30'])->assertOk();
        $this->assertSame(['accredited', 'not_in_scope'], [$this->answer(day: '2026-04-30'), $this->answer(day: '2026-05-01')]);
    }

    public function test_the_day_changes_at_midnight_where_the_laboratory_is(): void
    {
        $id = $this->certificate(['expires_on' => '2026-06-14']);
        $this->check($id, 'valid');
        $state = fn () => $this->by($this->viewer)->ask('GET', $this->lab('/accreditations'))->json('data.0.state');
        $this->assertSame('ends_soon', $state());
        $this->travelTo(Carbon::parse('2026-06-14 17:59:59', 'UTC'));
        $this->fresh();
        $this->assertSame('ends_soon', $state());
        $this->travelTo(Carbon::parse('2026-06-14 18:00', 'UTC')); // midnight in Dhaka
        $this->fresh();
        $this->assertSame('expired', $state());
        Laboratory::query()->whereKey($this->laboratory->id)->toBase()->update(['timezone' => 'America/New_York']);
        $this->fresh();
        $this->assertSame('ends_soon', $state());
    }

    public function test_certificates_are_kept_by_quality_people_and_open_for_readers(): void
    {
        $id = $this->certificate();
        $this->check($id, 'valid', key: $key = self::key())->assertCreated();
        $this->check($id, 'valid', key: $key)->assertCreated()->assertJsonCount(1, 'data.checks');
        $file = $this->upload('/laboratory-files', ['purpose' => 'certificate', 'id' => $id, 'file' => self::pdf()])->assertCreated()->json('data.id');
        $this->ask('DELETE', "/laboratory-files/{$file}")->assertConflict()->assertJsonPath('code', 'file_kept');
        foreach ([$this->analyst, $this->reader, $this->viewer, $this->manager] as $user) {
            $this->by($user)->ask('PUT', "/accreditations/{$id}", ['standard' => 'x', 'version' => 1])->assertForbidden();
            $this->ask('GET', $this->lab('/accreditations'))->assertJsonPath('data.0.marks', 'ILAC MRA')->assertJsonPath('data.0.files.0.id', $file);
            $this->ask('GET', "/laboratory-files/{$file}")->assertOk();
        }
        $this->by($this->head)->act('POST', $this->lab('/accreditations'), ['accreditation_body_id' => Accreditation::query()->value('accreditation_body_id'), 'standard' => 'x', 'certificate_number' => 'C-1'])->assertUnprocessable()->assertJsonValidationErrors('certificate_number');
    }
}

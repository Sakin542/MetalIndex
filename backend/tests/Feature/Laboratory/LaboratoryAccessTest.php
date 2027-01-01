<?php

namespace Tests\Feature\Laboratory;

use App\Enums\OrganizationRole;
use App\Enums\UserRole;
use App\Models\Organization;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Symfony\Component\HttpFoundation\StreamedResponse;

/** Who may see and do what: 404 for strangers, 403 for members without the permission. */
class LaboratoryAccessTest extends LaboratoryTestCase
{
    /**
     * Method and address => what two people get who are not in this laboratory: a researcher of the
     * organization, who reads profiles, and somebody of another laboratory or organization.
     * ResearchApiIsolationTest reads the keys. null: any refusal or empty answer will do.
     */
    public const ENDPOINTS = [
        'GET laboratory-options' => [200, 200], 'GET capabilities' => [200, 200], 'POST laboratories/duplicates' => [403, null], 'GET accreditation-bodies' => [200, 200], 'POST accreditation-bodies' => [403, null], 'PUT accreditation-bodies/{}' => [403, null],
        'GET laboratory-reports' => [200, 200], 'GET laboratory-reports/export' => [200, 200], 'POST laboratory-files' => [403, 404], 'GET laboratory-files/{}' => [404, 404], 'DELETE laboratory-files/{}' => [404, 404],
        'PUT laboratories/{}/state' => [403, 404], 'GET laboratories/{}/history' => [403, 404], 'GET laboratories/{}/logo' => [200, 404], 'POST laboratories/{}/logo' => [null, 404], 'DELETE laboratories/{}/logo' => [403, 404], 'GET laboratories/{}/dashboard' => [403, 404], 'GET laboratories/{}/capabilities' => [200, 404],
        'GET laboratories/{}/people' => [200, 404], 'POST laboratories/{}/people' => [403, 404], 'PUT laboratory-people/{}' => [403, 404], 'POST laboratory-people/{}/end' => [403, 404], 'GET laboratories/{}/authorizations' => [403, 404], 'POST laboratories/{}/authorizations' => [403, 404], 'POST laboratory-authorizations/{}/end' => [403, 404],
        'GET laboratories/{}/instruments' => [200, 404], 'POST laboratories/{}/instruments' => [403, 404], 'PUT instruments/{}/state' => [403, 404], 'GET instruments/{}/logs' => [403, 404], 'POST instruments/{}/logs' => [403, 404], 'GET instruments/{}/logs/export' => [403, 404], 'GET instruments/{}/calibrations' => [403, 404], 'POST instruments/{}/calibrations' => [403, 404], 'POST instruments/{}/permits' => [403, 404], 'GET instruments/{}/label' => [200, 404], 'POST instruments/{}/code' => [403, 404],
        'GET laboratories/{}/methods' => [200, 404], 'POST laboratories/{}/methods' => [403, 404], 'GET laboratory-methods/{}' => [200, 404], 'POST laboratory-methods/{}/versions' => [403, 404], 'PUT method-versions/{}' => [403, 404], 'PUT method-versions/{}/performances' => [403, 404], 'POST method-versions/{}/submit' => [403, 404], 'POST method-versions/{}/approve' => [403, 404], 'POST method-versions/{}/return' => [403, 404],
        'GET containers/{}/analysis-options' => [404, 404],
        'GET laboratories/{}/accreditations' => [200, 404], 'POST laboratories/{}/accreditations' => [403, 404], 'PUT accreditations/{}' => [403, 404], 'POST accreditations/{}/scope-lines' => [403, 404], 'POST accreditations/{}/scope-lines/{}/end' => [403, 404], 'POST accreditations/{}/checks' => [403, 404],
        'GET laboratories/{}/reports' => [200, 404], 'POST laboratories/{}/reports' => [403, 404], 'GET laboratories/{}/report-options' => [403, 404], 'GET laboratory-reports/{}' => [404, 404], 'PUT laboratory-reports/{}' => [404, 404], 'GET laboratory-reports/{}/file' => [404, 404], 'POST laboratory-reports/{}/file' => [404, 404],
        'POST laboratory-reports/{}/submit' => [404, 404], 'POST laboratory-reports/{}/review' => [404, 404], 'PUT laboratory-reports/{}/checks' => [404, 404], 'POST laboratory-reports/{}/accept' => [404, 404], 'POST laboratory-reports/{}/question' => [404, 404], 'POST laboratory-reports/{}/answer' => [404, 404], 'POST laboratory-reports/{}/withdraw' => [404, 404], 'POST laboratory-reports/{}/replace' => [404, 404],
    ];

    /** @return array<string, int> One of everything, in the laboratory */
    private function everything(): array
    {
        $this->upload($this->lab('/logo'), ['logo' => UploadedFile::fake()->image('x.png')])->assertOk();
        $i = $this->instrument();
        $method = $this->approvedMethod(['Pb'], ['sop_number' => 'Private remark', 'instrument_ids' => [$i->id]]);
        $authorization = $this->authorizes($this->analyst, $method['id'], ['evidence' => 'Private remark']);
        $member = $this->memberId($this->analyst);
        $this->ask('PUT', "/laboratory-people/{$member}", ['qualifications' => 'Private remark', 'version' => 1])->assertOk();
        $file = $this->upload('/laboratory-files', ['purpose' => 'training', 'id' => $member, 'text' => 'Private remark', 'file' => self::pdf()])->assertCreated()->json('data.id');
        $this->act('POST', "/instruments/{$i->id}/logs", ['kind' => 'repair', 'text' => 'Private remark'])->assertCreated();
        $body = $this->ask('POST', '/accreditation-bodies', ['name' => 'Board'])->assertCreated()->json('data.id');
        $a = $this->act('POST', $this->lab('/accreditations'), ['accreditation_body_id' => $body, 'standard' => 'x', 'certificate_number' => 'x'])->assertCreated()->json('data.id');
        $line = $this->ask('POST', "/accreditations/{$a}/scope-lines", ['heavy_metal_id' => $this->id('Pb'), 'sample_type' => 'groundwater', 'laboratory_method_id' => $method['id']])->assertCreated()->json('data.lines.0.id');
        [$bottle] = $this->bottles();
        $this->delivered([$bottle]);
        $report = $this->by($this->analyst)->act('POST', $this->lab('/reports'), ['number' => 'Private remark', 'container_ids' => [$bottle]])->assertCreated()->json('data');
        $version = $this->upload("/laboratory-reports/{$report['id']}/file", ['file' => self::pdf()])->assertSuccessful()->json('data.version');
        $this->act('POST', "/laboratory-reports/{$report['id']}/submit", ['version' => $version])->assertOk();

        return ['laboratories' => $this->laboratory->id, 'laboratory-people' => $member, 'laboratory-authorizations' => $authorization, 'instruments' => $i->id, 'laboratory-methods' => $method['id'], 'method-versions' => $method['versions'][0]['id'], 'containers' => $bottle,
            'accreditation-bodies' => $body, 'accreditations' => $a, 'scope-lines' => $line, 'laboratory-reports' => $report['id'], 'laboratory-files' => $file];
    }

    public function test_nobody_outside_gets_what_is_private_or_changes_anything(): void
    {
        $ids = $this->everything();
        $tables = ['laboratories', 'laboratory_members', 'laboratory_authorizations', 'instruments', 'instrument_logs', 'instrument_calibrations', 'laboratory_methods', 'laboratory_method_versions', 'accreditations', 'accreditation_scope_lines', 'accreditation_checks', 'laboratory_reports', 'attachments'];
        $state = fn () => array_map(fn (string $t) => DB::table($t)->orderBy('id')->get()->all(), $tables);
        $this->inLaboratory($colleague = $this->another(UserRole::LabAnalyst));
        $other = Organization::factory()->create();
        $foreign = $this->member(OrganizationRole::Owner, $other)->user;
        $this->fresh();
        $before = $state();
        $body = ['state' => 'suspended', 'reason' => 'x', 'version' => 1, 'role' => 'analyst', 'name' => 'x', 'laboratory_member_id' => $ids['laboratory-people'], 'laboratory_method_id' => $ids['laboratory-methods'], 'sample_types' => ['groundwater'], 'work' => ['analyse'], 'valid_from' => '2026-06-01', 'instrument_type' => 'x', 'no_serial_reason' => 'x',
            'kind' => 'repair', 'text' => 'x', 'code' => 'NEW', 'metal_ids' => [$this->id('Pb')], 'rows' => [], 'accreditation_body_id' => $ids['accreditation-bodies'], 'standard' => 'x', 'certificate_number' => 'y', 'heavy_metal_id' => $this->id('Pb'), 'sample_type' => 'groundwater', 'until_on' => '2026-06-14', 'checked_on' => '2026-06-14', 'url' => 'https://x.example.test',
            'number' => 'N-1', 'item' => 'title', 'answer' => 'present', 'purpose' => 'training', 'id' => $ids['laboratory-people']];
        $wrong = [];
        foreach ([[$this->another(UserRole::Researcher), $this->org->id, 0], [$colleague, $this->org->id, 1], [$foreign, $other->id, 1]] as [$who, $organization, $n]) {
            $this->actAs($who);
            foreach (self::ENDPOINTS as $endpoint => $expected) {
                [$method, $path] = explode(' ', $endpoint);
                $path = preg_replace_callback('#([a-z-]+)/\{\}#', fn (array $m) => "{$m[1]}/{$ids[$m[1]]}", $path);
                $url = str_ends_with($path, 'capabilities') ? "{$path}?metal_id={$this->id('Pb')}&sample_type=groundwater" : $path;
                $data = [...$body, 'request_key' => self::key()];
                str_ends_with($path, 'calibrations') && $data = [...$data, 'kind' => 'calibration', 'result' => 'passed', 'done_on' => '2026-06-14', 'done_by' => 'x'];
                str_starts_with($path, 'accreditations') && str_ends_with($path, 'checks') && $data['result'] = 'valid';
                str_ends_with($path, '/methods') && $data['kind'] = 'measurement';
                str_starts_with($path, 'instruments') && str_ends_with($path, '/state') && $data['state'] = 'retired';
                $upload = $method === 'POST' && ($path === 'laboratory-files' || str_ends_with($path, '/file'));
                $answer = $upload ? $this->post(self::API."/{$url}", [...$data, 'file' => self::pdf()], ['X-Organization-Id' => $organization, 'Accept' => 'application/json']) : $this->ask($method, "/{$url}", $method === 'GET' ? [] : $data, $organization);
                $ok = $expected[$n] === null ? in_array($answer->getStatusCode(), [200, 201, 403, 404, 422], true) : $expected[$n] === $answer->getStatusCode();
                $ok || $wrong[] = "{$endpoint}, person {$who->id}: {$answer->getStatusCode()} instead of {$expected[$n]} ".substr((string) $answer->getContent(), 0, 200);
                $text = $answer->baseResponse instanceof StreamedResponse ? $answer->streamedContent() : (string) $answer->getContent();
                str_contains($text, 'Private remark') && $wrong[] = "{$endpoint} tells person {$who->id} something private";
            }
        }
        $this->assertSame([], $wrong);
        $this->assertEquals($before, $state());
    }

    public function test_every_role_on_every_kind_of_action(): void
    {
        $ids = $this->everything();
        $draft = $this->draftMethod()['versions'][0]['id'];
        $wrong = [];
        // admin, laboratory manager, quality, analyst, read only, manager of the project, researcher of it, viewer of it.
        // 409 and 422 are answers to somebody who may: the version or the values are wrong on purpose.
        foreach ([
            ['GET', $this->lab(), [], [200, 200, 200, 200, 200, 200, 200, 200]],
            ['PUT', $this->lab(), ['phone' => '1', 'version' => 99], [409, 409, 403, 403, 403, 403, 403, 403]],
            ['PUT', $this->lab('/state'), ['state' => 'suspended', 'reason' => 'x', 'version' => 99], [409, 403, 403, 403, 403, 403, 403, 403]],
            ['GET', $this->lab('/dashboard'), [], [200, 200, 200, 200, 200, 403, 403, 403]],
            ['GET', $this->lab('/history'), [], [200, 200, 200, 200, 200, 403, 403, 403]],
            ['GET', $this->lab('/people'), [], [200, 200, 200, 200, 200, 200, 200, 200]],
            ['PUT', "/laboratory-people/{$ids['laboratory-people']}", ['job_title' => 'x', 'version' => 99], [409, 409, 403, 403, 403, 403, 403, 403]],
            ['POST', $this->lab('/authorizations'), ['laboratory_member_id' => 9999, 'laboratory_method_id' => 1, 'sample_types' => ['soil'], 'work' => ['analyse'], 'valid_from' => '2026-06-01'], [422, 422, 403, 403, 403, 403, 403, 403]],
            ['GET', $this->lab('/authorizations'), [], [200, 200, 200, 200, 200, 403, 403, 403]],
            ['GET', "/instruments/{$ids['instruments']}", [], [200, 200, 200, 200, 200, 200, 200, 200]],
            ['PUT', "/instruments/{$ids['instruments']}", ['room' => 'x', 'version' => 99], [409, 409, 403, 403, 403, 403, 403, 403]],
            ['PUT', "/instruments/{$ids['instruments']}/state", ['state' => 'in_use', 'reason' => 'x', 'version' => 99], [409, 409, 403, 409, 403, 403, 403, 403]],
            ['GET', "/instruments/{$ids['instruments']}/logs", [], [200, 200, 200, 200, 200, 403, 403, 403]],
            ['PUT', "/method-versions/{$draft}", ['technique' => 'x', 'version' => 99], [409, 409, 403, 409, 403, 404, 404, 404]],
            ['POST', "/method-versions/{$draft}/return", ['reason' => 'x', 'version' => 99], [409, 409, 409, 403, 403, 404, 404, 404]],
            ['PUT', "/accreditations/{$ids['accreditations']}", ['note' => 'x', 'version' => 99], [409, 409, 409, 403, 403, 403, 403, 403]],
            ['GET', "/laboratory-reports/{$ids['laboratory-reports']}", [], [200, 200, 200, 200, 200, 200, 200, 200]],
            ['GET', "/laboratory-reports/{$ids['laboratory-reports']}/file", [], [200, 200, 200, 200, 200, 200, 200, 200]],
            ['POST', "/laboratory-reports/{$ids['laboratory-reports']}/review", ['version' => 99], [409, 409, 409, 403, 403, 409, 403, 403]],
            ['POST', "/laboratory-reports/{$ids['laboratory-reports']}/withdraw", ['reason' => 'x', 'version' => 99], [409, 409, 409, 403, 403, 403, 403, 403]],
        ] as [$method, $path, $data, $expected]) {
            foreach ([$this->boss, $this->head, $this->quality, $this->analyst, $this->reader, $this->manager, $this->researcher, $this->viewer] as $n => $user) {
                $answer = $method === 'GET' ? $this->by($user)->ask('GET', $path) : $this->by($user)->act($method, $path, $data);
                $expected[$n] === $answer->getStatusCode() || $wrong[] = "{$method} {$path} {$n}: {$answer->getStatusCode()} instead of {$expected[$n]}";
            }
        }
        $this->assertSame([], $wrong);
    }

    /** Somebody who only works in the laboratory learns nothing about the project of a sample. */
    public function test_the_laboratory_does_not_learn_about_the_project(): void
    {
        $ids = $this->everything();
        $this->project->forceFill(['name' => 'Hidden project', 'project_code' => 'HID-99'])->save();
        $this->fresh();
        foreach (["/laboratory-reports/{$ids['laboratory-reports']}", '/laboratory-reports', $this->lab('/report-options'), $this->lab('/dashboard'), $this->lab('/reports')] as $path) {
            $text = $this->by($this->analyst)->ask('GET', $path)->assertOk()->getContent();
            $this->assertStringNotContainsString('Hidden project', $text, $path);
            $this->assertStringNotContainsString('HID-99', $text, $path);
        }
        $this->assertStringNotContainsString('Hidden project', $this->ask('GET', '/laboratory-reports/export')->streamedContent());
    }
}

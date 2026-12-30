<?php

namespace Tests\Feature\Field;

use App\Models\ActivityLog;
use App\Models\Sample;
use App\Models\SamplingSite;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/** Start, pause, finish and reopen; sites that are proposed; what is missing before a visit is finished. */
class VisitTest extends FieldTestCase
{
    protected ?array $requirements = ['photos' => ['site_overview', 'equipment'], 'qc' => ['field_blank' => 1]];

    /** @return array<string, array<string, mixed>> */
    private function problems(): array
    {
        return array_column($this->ask('GET', "/visits/{$this->visitId}/validation")->assertOk()->json('data.problems'), null, 'rule');
    }

    public function test_the_course_of_a_visit(): void
    {
        $at = "/visits/{$this->visitId}";
        $this->ask('POST', "{$at}/pause")->assertConflict();
        $this->ask('POST', "{$at}/finish")->assertConflict();
        $this->ask('POST', "{$at}/start")->assertOk()->assertJsonPath('data.visit.status', 'in_progress');
        $this->ask('POST', "{$at}/pause")->assertOk()->assertJsonPath('data.visit.paused_at', now()->utc()->toIso8601String());
        $this->ask('POST', "{$at}/resume")->assertOk()->assertJsonPath('data.visit.paused_at', null);
        $this->ask('PUT', "{$at}/sites/{$this->sites[0]->id}/status", ['status' => 'skipped'])->assertUnprocessable();
        $this->ask('PUT', "{$at}/sites/{$this->sites[0]->id}/status", ['status' => 'skipped', 'reason' => 'Flooded'])->assertOk()->assertJsonPath('data.sites.0.progress.reason', 'Flooded');
        $this->ask('PUT', "{$at}/sites/{$this->place->id}/status", ['status' => 'done'])->assertUnprocessable(); // not of this visit
        $answer = $this->ask('POST', "{$at}/finish")->assertUnprocessable()->assertJsonPath('code', 'visit_not_ready');
        $this->assertEqualsCanonicalizing(['site_open', 'photo_missing_equipment', 'qc_missing_field_blank'], array_column($answer->json('data.problems'), 'rule'));
        $this->assertSame(1, ActivityLog::query()->where('action', 'field_visit_start')->count());
    }

    public function test_warnings_need_a_reason_and_errors_a_solution(): void
    {
        $this->start();
        foreach ($this->sites as $site) {
            $this->saved($this->water(['sampling_site_id' => "#{$site->id}", 'latitude' => (float) $site->latitude, 'longitude' => (float) $site->longitude]));
            $this->saved($this->item('site_status', ['site' => "#{$site->id}", 'status' => 'done']));
        }
        $reasons = ['photo_missing_equipment@visit' => 'Battery', 'qc_missing_field_blank@visit' => 'No bottles left'];
        $this->assertSame('visit_not_ready', $this->send($this->item('finish', ['at' => now()->toIso8601String(), 'reasons' => $reasons]))['code']);
        foreach ($this->sites as $site) {
            $reasons["photo_missing_site_overview@#{$site->id}"] = 'Battery';
        }
        // The signature still waits on the phone that finishes; what waits on another phone has to be answered.
        $this->package();
        $this->package($other = (string) Str::uuid());
        $left = [['visit_id' => $this->visitId, 'waiting' => 1, 'drafts' => 0]];
        $finish = fn () => $this->item('finish', ['at' => now()->toIso8601String(), 'reasons' => $reasons]);
        $this->sync([], $left, $other)->assertOk();
        $this->assertSame('visit_not_ready', $this->sync([$finish()], $left)->json('data.results.0.code'));
        $this->sync([], [['visit_id' => $this->visitId, 'waiting' => 0, 'drafts' => 0]], $other)->assertOk();
        $this->assertSame('saved', $this->sync([$finish()], $left)->json('data.results.0.status'));
        $this->assertSame(['completed', 4], [$this->visit()->status->value, count($this->visit()->field_reasons)]);
        $this->assertSame('No bottles left', $this->problems()['qc_missing_field_blank']['reason']);
        $this->assertSame('info', $this->problems()['signature_missing']['level']);
    }

    public function test_what_is_unusual_about_a_sample(): void
    {
        $this->setting('field_gps_accuracy_m', 10);
        $this->actAs($this->researcher);
        $this->start();
        $this->saved($this->water(['gps_accuracy' => 40, 'latitude' => 23.9, 'readings' => [['parameter' => 'ph', 'value' => 13, 'unit' => 'pH']], 'collection_date' => '2026-06-10', 'is_filtered' => null,
            'field_reasons' => ['poor_accuracy' => 'Under trees']]));
        $problems = $this->problems();
        foreach (['poor_accuracy' => 'gps_accuracy', 'far_from_site' => 'latitude', 'unusual_ph' => 'readings.ph', 'outside_visit' => 'collection_date'] as $rule => $field) {
            $this->assertSame(['warning', $field], [$problems[$rule]['level'], $problems[$rule]['field']], $rule);
        }
        $this->assertSame('Under trees', $problems['poor_accuracy']['reason']);
        $this->assertSame('info', $problems['filter_unknown']['level']);
        $this->assertSame('info', $problems['holding_not_set']['level']);
        $this->assertStringContainsString('Holding time not set', $problems['holding_not_set']['message']);
    }

    public function test_a_proposed_site_is_approved(): void
    {
        $uuid = (string) Str::uuid();
        $site = ['site_name' => 'New bend', 'site_type' => 'river', 'sampling_environment' => 'water', 'latitude' => 23.76, 'longitude' => 90.36, 'coordinate_source' => 'gps', 'reason' => 'Bridge closed'];
        $this->assertArrayHasKey('reason', $this->send($this->item('site', [...$site, 'reason' => '']))['errors']);
        $this->assertArrayHasKey('latitude', $this->send($this->item('site', [...$site, 'latitude' => 0, 'longitude' => 0]))['errors']);
        $id = $this->saved($this->item('site', $site, $uuid))['id'];
        $this->assertSame(1, DB::table('notifications')->where('notifiable_id', $this->manager->id)->where('type', 'field_decision')->count());
        // Not a site of the project yet.
        $this->by($this->manager)->ask('POST', "{$this->path}/samples", $this->record(['sampling_site_id' => $id]))->assertUnprocessable();
        $this->by($this->researcher)->ask('POST', "/visits/{$this->visitId}/sites/{$id}/decision", ['approve' => true])->assertForbidden();
        $this->by($this->manager)->ask('POST', "/visits/{$this->visitId}/sites/{$id}/decision", ['approve' => true])->assertOk();
        $this->assertSame('active', SamplingSite::query()->findOrFail($id)->site_status->value);
        $this->ask('POST', "/visits/{$this->visitId}/sites/{$id}/decision", ['approve' => false, 'reason' => 'x'])->assertConflict();
    }

    public function test_a_refused_site_gives_its_samples_to_another_one(): void
    {
        [$uuid, $sample] = [(string) Str::uuid(), (string) Str::uuid()];
        $id = $this->saved($this->item('site', ['site_name' => 'New bend', 'site_type' => 'river', 'sampling_environment' => 'water', 'latitude' => 23.76, 'longitude' => 90.36, 'coordinate_source' => 'gps', 'reason' => 'Bridge closed'], $uuid))['id'];
        $this->saved($this->water(['sampling_site_id' => $uuid, 'unplanned_reason' => 'New place'], $sample));
        $this->by($this->manager)->ask('POST', "/visits/{$this->visitId}/sites/{$id}/decision", ['approve' => false, 'reason' => 'Private land'])->assertUnprocessable()->assertJsonValidationErrors('replace_with');
        $this->ask('POST', "/visits/{$this->visitId}/sites/{$id}/decision", ['approve' => false, 'reason' => 'Private land', 'replace_with' => $this->sites[0]->id])->assertOk();
        $this->assertSame($this->sites[0]->id, $this->sampleOf($sample)->sampling_site_id);
        $this->assertSame('archived', SamplingSite::query()->findOrFail($id)->site_status->value);
    }

    public function test_the_package_has_all_a_phone_needs(): void
    {
        $this->project->studyArea()->firstOrFail()->update(['boundary' => self::box()]);
        $data = $this->package()->assertOk()->json('data');
        foreach (['visit', 'sites', 'points', 'samples', 'notes', 'photos', 'signatures', 'problems', 'options', 'project', 'settings', 'site_types', 'photo_categories', 'note_choices', 'field_codes', 'free_codes', 'server_time'] as $key) {
            $this->assertArrayHasKey($key, $data);
        }
        $this->assertCount(2, $data['sites']);
        $this->assertSame(['GPS', 'Cooler'], $data['visit']['equipment']);
        $this->assertSame('Polygon', $data['project']['study_area']['type'] ?? null);
        $this->assertNull($data['settings']['gps_accuracy_m']);
        $this->assertTrue($data['visit']['can_collect']);
        $this->assertSame(1, ActivityLog::query()->where('action', 'field_visit_downloaded')->count());
    }

    public function test_the_number_of_queries_does_not_grow(): void
    {
        $count = function (): int {
            DB::flushQueryLog();
            DB::enableQueryLog();
            $this->package()->assertOk();
            $this->by($this->manager)->ask('GET', "{$this->path}/field-monitor")->assertOk();
            $this->actAs($this->researcher);

            return tap(count(DB::getQueryLog()), fn () => DB::disableQueryLog());
        };
        $this->start();
        $this->saved($this->water(['field_code' => 'one', 'readings' => [['parameter' => 'ph', 'value' => 7, 'unit' => 'pH']]]));
        $this->saved($this->item('note', ['kind' => 'note', 'body' => 'x']));
        $count();
        $few = $count();
        $this->sync(array_map(fn (int $i) => $this->water(['unplanned_reason' => 'More', 'field_code' => "m{$i}", 'readings' => [['parameter' => 'ph', 'value' => 7, 'unit' => 'pH']]]), range(1, 15)))->assertOk();
        $this->sync(array_map(fn (int $i) => $this->item('note', ['kind' => 'note', 'body' => "n{$i}"]), range(1, 15)))->assertOk();
        $this->assertSame(16, Sample::query()->count());
        $this->assertLessThanOrEqual($few + 2, $count());
    }
}

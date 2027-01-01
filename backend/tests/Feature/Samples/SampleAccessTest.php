<?php

namespace Tests\Feature\Samples;

use App\Models\Organization;
use App\Models\Sample;
use App\Models\User;

/** Who may do what with a sample. */
class SampleAccessTest extends SampleTestCase
{
    /** @return array<string, int> what => HTTP status */
    private function tries(User $who, array $sample): array
    {
        $this->actAs($who);
        $id = $sample['id'];
        $version = Sample::query()->findOrFail($id)->version;

        return [
            'list' => $this->ask('GET', "{$this->path}/samples")->status(), 'show' => $this->ask('GET', "/samples/{$id}")->status(), 'history' => $this->ask('GET', "/samples/{$id}/history")->status(),
            'create' => $this->ask('POST', "{$this->path}/samples", $this->record())->status(),
            // An old version: 409 says that the person got as far as that.
            'edit' => $this->ask('PUT', "/samples/{$id}", ['weather' => 'Rain', 'version' => $version - 1])->status(),
            'status' => $this->ask('PUT', "/samples/{$id}/status", ['status' => 'stored', 'version' => $version - 1])->status(),
            'readings' => $this->ask('PUT', "/samples/{$id}/readings", ['readings' => [], 'version' => $version - 1])->status(),
            'container' => $this->ask('POST', "/samples/{$id}/containers", ['type' => 'glass_jar', 'version' => $version - 1])->status(),
            'delete' => $this->ask('DELETE', "/samples/{$id}")->status(),
        ];
    }

    private const READ = ['list' => 200, 'show' => 200, 'history' => 200];

    private const WRITE = ['edit' => 409, 'status' => 409, 'readings' => 409, 'container' => 409];

    private const REFUSED = ['create' => 403, 'edit' => 403, 'status' => 403, 'readings' => 403, 'container' => 403, 'delete' => 403];

    public function test_managers_do_everything_and_researchers_their_own_samples(): void
    {
        $sample = $this->add(['collected_by' => $this->researcher->id]);
        $this->assertEquals([...self::READ, 'create' => 201, ...self::WRITE, 'delete' => 409], $this->tries($this->manager, $sample));
        $this->assertEquals([...self::READ, 'create' => 201, ...self::WRITE, 'delete' => 403], $this->tries($this->researcher, $sample));
        $theirs = $this->by($this->manager)->add(['collected_by' => $this->manager->id]);
        $this->assertEquals([...self::READ, ...self::REFUSED, 'create' => 201], $this->tries($this->researcher, $theirs));
        // In the team of the sample they are assigned to it.
        $team = $this->by($this->manager)->add(['collected_by' => $this->manager->id, 'team' => [$this->researcher->id]]);
        $this->assertSame(409, $this->tries($this->researcher, $team)['edit']);
    }

    public function test_viewers_only_look_and_do_not_see_the_notes(): void
    {
        $sample = $this->add(['notes' => 'The owner was rude']);
        $this->assertArrayHasKey('notes', $sample);
        $this->assertEquals([...self::READ, ...self::REFUSED], $this->tries($this->viewer, $sample));
        $this->assertStringNotContainsString('rude', $this->ask('GET', "/samples/{$sample['id']}")->content().$this->ask('GET', "/samples/{$sample['id']}/history")->content());
    }

    public function test_analysts_see_what_went_to_a_laboratory(): void
    {
        $sample = $this->add();
        $none = array_fill_keys(['show', 'history', 'edit', 'status', 'readings', 'container', 'delete'], 404);
        $this->assertEquals([...$none, 'list' => 200, 'create' => 403], $this->tries($this->analyst, $sample));
        $this->ask('GET', "{$this->path}/samples")->assertJsonCount(0, 'data');
        // To another laboratory: still nothing.
        $this->sentTo($this->inLaboratory(), $sample['id']);
        $this->assertEquals([...$none, 'list' => 200, 'create' => 403], $this->tries($this->analyst, $sample));
        $this->sentTo($this->inLaboratory($this->analyst), $sample['id']);
        $this->assertEquals([...self::READ, ...self::REFUSED], $this->tries($this->analyst, $sample));
    }

    public function test_others_do_not_learn_that_it_exists(): void
    {
        $sample = $this->add();
        $this->assertSame([404], array_values(array_unique($this->tries($this->newcomer(), $sample))));
        $this->project->members()->detach($this->researcher->id);
        $this->fresh();
        $this->assertSame([404], array_values(array_unique($this->tries($this->researcher, $sample))));
    }

    public function test_a_stopped_project_is_read_only(): void
    {
        $sample = $this->add();
        foreach (['on_hold', 'completed', 'archived'] as $status) {
            $this->setStatus($status);
            $this->fresh();
            $answers = $this->tries($this->manager, $sample);
            $this->assertEquals(self::READ, array_intersect_key($answers, self::READ), $status);
            $this->assertSame([], array_diff(array_diff_key($answers, self::READ), [403, 409]), $status);
            $this->ask('PUT', "/samples/{$sample['id']}", ['weather' => 'Rain', 'version' => $sample['version']])->assertStatus($answers['edit']);
            $this->assertNull(Sample::query()->findOrFail($sample['id'])->weather);
        }
    }

    public function test_another_organization_finds_nothing(): void
    {
        $sample = $this->add();
        $other = Organization::factory()->create();
        $this->member(user: $this->manager, organization: $other);
        $this->ask('GET', "/samples/{$sample['id']}", organization: $other->id)->assertNotFound();
        $this->ask('GET', '/samples', organization: $other->id)->assertOk()->assertJsonCount(0, 'data');
    }
}

<?php

namespace Tests\Feature\Laboratory;

use App\Enums\UserRole;
use App\Models\LaboratoryAuthorization;
use App\Models\LaboratoryMember;
use App\Models\User;

/** Who works in a laboratory, and for which method each person is authorized. */
class PeopleTest extends LaboratoryTestCase
{
    public function test_people_are_added_without_making_accounts(): void
    {
        $person = $this->another(UserRole::LabAnalyst);
        $users = User::query()->count();
        $add = ['user_id' => $person->id, 'role' => 'analyst', 'job_title' => 'Chemist', 'starts_on' => '2026-06-01'];
        $id = $this->by($this->head)->ask('POST', $this->lab('/people'), $add)->assertCreated()->assertJsonPath('data.login', true)->json('data.id');
        $this->ask('POST', $this->lab('/people'), $add)->assertCreated()->assertJsonPath('data.id', $id); // sent twice
        $this->ask('POST', $this->lab('/people'), ['name' => 'External Helper', 'role' => 'analyst'])->assertCreated()->assertJsonPath('data.login', false);
        $this->ask('POST', $this->lab('/people'), ['name' => 'External Helper', 'role' => 'quality'])->assertUnprocessable()->assertJsonValidationErrors('role');
        $this->ask('POST', $this->lab('/people'), ['role' => 'analyst'])->assertUnprocessable();
        $outside = $this->user(UserRole::LabAnalyst);
        $this->ask('POST', $this->lab('/people'), ['user_id' => $outside->id, 'role' => 'analyst'])->assertUnprocessable()->assertJsonValidationErrors('user_id');
        $this->assertSame($users + 1, User::query()->count()); // only the one made in this test
    }

    public function test_only_the_organization_names_laboratory_managers(): void
    {
        $person = $this->another(UserRole::LabAnalyst);
        $this->by($this->head)->ask('POST', $this->lab('/people'), ['user_id' => $person->id, 'role' => 'manager'])->assertForbidden();
        $own = LaboratoryMember::query()->findOrFail($this->memberId($this->analyst));
        $this->ask('PUT', "/laboratory-people/{$own->id}", ['role' => 'manager', 'version' => $own->version])->assertForbidden();
        $this->by($this->boss)->ask('POST', $this->lab('/people'), ['user_id' => $person->id, 'role' => 'manager'])->assertCreated();
        $this->by($this->analyst)->ask('POST', $this->lab('/people'), ['name' => 'X', 'role' => 'analyst'])->assertForbidden();
    }

    public function test_contact_details_and_training_files_are_for_the_person_and_the_managers(): void
    {
        $id = $this->memberId($this->analyst);
        $this->by($this->head)->ask('PUT', "/laboratory-people/{$id}", ['phone' => '0155-secret', 'qualifications' => 'MSc secret', 'version' => LaboratoryMember::query()->findOrFail($id)->version])->assertOk();
        $file = $this->upload('/laboratory-files', ['purpose' => 'training', 'id' => $id, 'file' => self::pdf()])->assertCreated()->assertJsonPath('data.scan_state', 'not_scanned')->json('data.id');
        foreach ([[$this->head, true], [$this->analyst, true], [$this->boss, true], [$this->quality, false], [$this->reader, false], [$this->viewer, false], [$this->manager, false]] as [$user, $may]) {
            $text = $this->by($user)->ask('GET', $this->lab('/people'))->assertOk()->getContent();
            $this->assertSame($may, str_contains($text, 'secret'), "user {$user->id}");
            $this->assertSame($may, str_contains($text, '"purpose":"training"'));
            $this->ask('GET', "/laboratory-files/{$file}")->assertStatus($may ? 200 : 404);
        }
        $this->assertStringNotContainsString('secret', json_encode(\App\Models\ActivityLog::query()->get()));
    }

    public function test_a_membership_that_ends_closes_everything_at_once_and_the_name_stays(): void
    {
        $method = $this->approvedMethod();
        $this->authorizes($this->analyst, $method['id']);
        [$a] = $this->bottles();
        $this->delivered([$a]);
        $id = $this->memberId($this->analyst);
        $this->by($this->head)->ask('POST', "/laboratory-people/{$id}/end", [])->assertUnprocessable();
        $this->ask('POST', "/laboratory-people/{$id}/end", ['reason' => 'Left'])->assertOk();
        $this->by($this->analyst)->ask('GET', "/containers/{$a}")->assertNotFound();
        $this->ask('GET', $this->lab('/authorizations'))->assertForbidden();
        $this->assertNotNull(LaboratoryMember::query()->findOrFail($id)->ended_at);
        $this->by($this->head)->ask('GET', $this->lab('/people?ended=1'))->assertJsonFragment(['id' => $id, 'end_reason' => 'Left', 'name' => $this->analyst->name]);
        $this->assertNotContains($id, array_column($this->ask('GET', $this->lab('/people'))->json('data'), 'id'));
    }

    public function test_an_authorization_counts_from_its_first_to_its_last_day(): void
    {
        $method = $this->approvedMethod();
        $other = $this->approvedMethod();
        [$a] = $this->bottles();
        $this->delivered([$a]);
        $start = fn () => $this->by($this->analyst)->act('POST', "/containers/{$a}/analysis-use", ['metal_ids' => [$this->id('Pb')], 'reason' => 'ok', 'laboratory_method_version_id' => $method['versions'][0]['id']]);
        $none = fn () => $start()->assertForbidden()->assertJsonPath('code', 'not_authorized');
        $none();
        foreach ([['valid_from' => '2026-06-15'], ['valid_from' => '2026-05-01', 'valid_until' => '2026-06-13'], ['work' => ['prepare']], ['sample_types' => ['soil']]] as $wrong) {
            $this->authorizes($this->analyst, $method['id'], $wrong);
            $none();
        }
        $this->authorizes($this->analyst, $other['id']); // for another method
        $none();
        $id = $this->authorizes($this->analyst, $method['id'], ['valid_until' => '2026-06-14']); // ends today: today still counts
        $this->by($this->analyst)->ask('GET', "/containers/{$a}/analysis-options?metal_ids[]={$this->id('Pb')}")->assertOk()->assertJsonPath('data.methods.0.authorized', true);
        $use = $start()->assertCreated()->json('data.id');
        $this->assertDatabaseHas('analysis_uses', ['id' => $use, 'laboratory_authorization_id' => $id, 'laboratory_method_version_id' => $method['versions'][0]['id']]);

        // Ending it blocks new work and leaves the old record alone.
        $this->act('POST', "/analysis-uses/{$use}/end", ['outcome' => 'returned', 'amount' => 1, 'unit' => 'mL'])->assertOk();
        $this->by($this->head)->ask('POST', "/laboratory-authorizations/{$id}/end", ['reason' => 'Retraining'])->assertOk()->assertJsonPath('data.state', 'ended');
        $none();
        $this->assertDatabaseHas('analysis_uses', ['id' => $use, 'laboratory_authorization_id' => $id]);
    }

    public function test_nobody_approves_their_own_authorization(): void
    {
        $method = $this->approvedMethod();
        $body = ['laboratory_method_id' => $method['id'], 'sample_types' => ['groundwater'], 'work' => ['analyse'], 'valid_from' => '2026-06-01'];
        $this->by($this->head)->act('POST', $this->lab('/authorizations'), [...$body, 'laboratory_member_id' => $this->memberId($this->head)])->assertForbidden()->assertJsonPath('code', 'own_authorization');
        $this->by($this->boss)->act('POST', $this->lab('/authorizations'), [...$body, 'laboratory_member_id' => $this->memberId($this->head)], $key = self::key())->assertCreated()->assertJsonPath('data.approved_by', $this->boss->name);
        $this->act('POST', $this->lab('/authorizations'), [...$body, 'laboratory_member_id' => $this->memberId($this->head)], $key)->assertCreated();
        $this->assertSame(1, LaboratoryAuthorization::query()->count());
        foreach ([$this->quality, $this->analyst, $this->reader] as $user) {
            $this->by($user)->act('POST', $this->lab('/authorizations'), [...$body, 'laboratory_member_id' => $this->memberId($this->analyst)])->assertForbidden();
        }
        $name = $this->by($this->head)->ask('POST', $this->lab('/people'), ['name' => 'Helper', 'role' => 'analyst'])->json('data.id');
        $this->act('POST', $this->lab('/authorizations'), [...$body, 'laboratory_member_id' => $name, 'work' => ['authorize']])->assertUnprocessable();
    }
}

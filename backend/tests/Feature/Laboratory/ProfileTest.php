<?php

namespace Tests\Feature\Laboratory;

use App\Enums\OrganizationRole;
use App\Models\Laboratory;
use App\Models\LaboratoryStateChange;
use App\Models\Organization;
use Illuminate\Http\UploadedFile;

/** Profiles of laboratories and their states. */
class ProfileTest extends LaboratoryTestCase
{
    private const PROFILE = [
        'name' => 'River Analysis Centre', 'name_bn' => 'নদী বিশ্লেষণ কেন্দ্র', 'laboratory_code' => 'RAC', 'type' => 'university', 'registration_number' => 'REG-7', 'address' => '12 Lake Road, Dhaka', 'country' => 'BD', 'latitude' => 23.7, 'longitude' => 90.4, 'phone' => '+880 2 1', 'email' => 'lab@example.test',
        'website' => 'https://lab.example.test', 'timezone' => 'Asia/Dhaka', 'opening_hours' => 'Sun-Thu 9-17', 'sample_types' => ['soil', 'groundwater'], 'delivery_instructions' => 'Back door', 'contacts' => ['samples' => ['name' => 'S. Desk', 'email' => 'samples@example.test', 'phone' => null]],
    ];

    public function test_an_admin_adds_a_laboratory_as_a_draft_and_sees_what_is_missing(): void
    {
        $data = $this->ask('POST', '/laboratories', self::PROFILE)->assertCreated()->assertJsonPath('data.status', 'draft')->assertJsonPath('data.name_bn', self::PROFILE['name_bn'])->assertJsonPath('data.contacts.samples.name', 'S. Desk')->json('data');
        $this->assertSame(['address' => true, 'contact' => true, 'sample_types' => true, 'manager' => false, 'analyst' => false, 'instrument' => false, 'method' => false, 'accreditation' => false], array_column($data['readiness'], 'done', 'key'));
        $this->assertDatabaseHas('activity_logs', ['action' => 'laboratory_created', 'subject_id' => $data['id'], 'organization_id' => $this->org->id]);
        foreach ([$this->head, $this->analyst, $this->manager, $this->viewer] as $user) {
            $this->by($user)->ask('POST', '/laboratories', [...self::PROFILE, 'laboratory_code' => 'X'])->assertForbidden();
        }
        // A new laboratory without a code gets one of its own.
        $this->by($this->boss)->ask('POST', '/laboratories', ['name' => 'Other', 'country' => 'BD'])->assertCreated()->assertJsonPath('data.laboratory_code', fn ($code) => str_starts_with($code, 'LAB-'));
    }

    public function test_wrong_values_are_refused(): void
    {
        foreach ([['website' => 'javascript:alert(1)'], ['latitude' => 91], ['timezone' => 'Mars/Base'], ['type' => 'x'], ['sample_types' => ['gold']], ['contacts' => ['samples' => ['email' => 'x']]], ['contacts' => ['boss' => []]], ['country' => 'Bangladesh']] as $wrong) {
            $this->ask('POST', '/laboratories', [...self::PROFILE, ...$wrong])->assertUnprocessable();
        }
        $this->assertSame(1, Laboratory::query()->count());
    }

    public function test_a_similar_laboratory_is_shown_and_the_person_decides(): void
    {
        $this->ask('POST', '/laboratories', self::PROFILE)->assertCreated();
        foreach ([['name' => 'River analysis  centre', 'x' => 'name'], ['name' => 'Else', 'registration_number' => 'reg 7', 'x' => 'registration number'], ['name' => 'Else', 'address' => '12, Lake Road Dhaka', 'x' => 'address']] as $same) {
            $this->ask('POST', '/laboratories/duplicates', $same)->assertOk()->assertJsonCount(1, 'data')->assertJsonPath('data.0.same.0', $same['x']);
            $this->ask('POST', '/laboratories', [...$same, 'country' => 'BD'])->assertConflict()->assertJsonPath('code', 'possible_duplicate');
        }
        $this->ask('POST', '/laboratories', ['name' => 'River Analysis Centre', 'country' => 'BD', 'confirmed' => true])->assertCreated();
        // Nothing is said about laboratories of others.
        $other = Organization::factory()->create();
        $boss = $this->member(OrganizationRole::Owner, $other)->user;
        $this->actAs($boss);
        $this->ask('POST', '/laboratories/duplicates', ['name' => 'River Analysis Centre'], $other->id)->assertOk()->assertJsonCount(0, 'data');
    }

    public function test_two_people_editing_do_not_lose_a_change(): void
    {
        $v = $this->laboratory->refresh()->version;
        $this->by($this->head)->ask('PUT', $this->lab(), ['phone' => '1', 'version' => $v])->assertOk()->assertJsonPath('data.version', $v + 1);
        $this->by($this->boss)->ask('PUT', $this->lab(), ['phone' => '2', 'version' => $v])->assertConflict()->assertJsonPath('code', 'edit_conflict');
        $this->assertSame('1', $this->laboratory->refresh()->phone);
        $this->by($this->quality)->ask('PUT', $this->lab(), ['phone' => '3', 'version' => $v + 1])->assertForbidden();
    }

    public function test_every_change_of_state_that_is_not_allowed_is_refused(): void
    {
        $allowed = ['draft' => ['active', 'archived'], 'active' => ['suspended', 'archived'], 'suspended' => ['active', 'archived'], 'archived' => ['draft']];
        foreach (array_keys($allowed) as $from) {
            foreach (array_keys($allowed) as $to) {
                Laboratory::query()->whereKey($this->laboratory->id)->toBase()->update(['status' => $from, 'version' => 1]);
                $answer = $this->ask('PUT', $this->lab('/state'), ['state' => $to, 'reason' => 'Test', 'version' => 1]);
                $ok = in_array($to, $allowed[$from], true);
                $this->assertSame($ok ? 200 : 409, $answer->status(), "{$from} to {$to}");
                $ok || $answer->assertJsonPath('code', 'state_not_allowed');
                $this->assertSame($ok ? $to : $from, $this->laboratory->refresh()->status->value);
            }
        }
        $this->assertSame(7, LaboratoryStateChange::query()->where('subject_type', 'laboratory')->where('user_id', $this->boss->id)->count());
    }

    public function test_suspending_needs_a_reason_and_an_admin(): void
    {
        $v = $this->laboratory->refresh()->version;
        $this->ask('PUT', $this->lab('/state'), ['state' => 'suspended', 'version' => $v])->assertUnprocessable()->assertJsonValidationErrors('reason');
        $this->by($this->head)->ask('PUT', $this->lab('/state'), ['state' => 'suspended', 'reason' => 'x', 'version' => $v])->assertForbidden();
    }

    public function test_a_suspended_laboratory_finishes_what_was_sent_and_gets_nothing_new(): void
    {
        [[$a], [$b]] = [$this->bottles(), $this->bottles()];
        $sent = $this->onTheWay([$a]);
        $draft = $this->prepare([$b]);
        $this->by($this->boss)->ask('PUT', $this->lab('/state'), ['state' => 'suspended', 'reason' => 'Flood', 'version' => $this->laboratory->refresh()->version])->assertOk();
        // Whoever sent something and who leads the project are told, and nobody else.
        foreach ([$this->researcher, $this->manager] as $user) {
            $this->assertStringContainsString('Flood', $user->notifications()->where('type', 'laboratory_state')->sole()->data['message']);
        }
        $this->assertSame(0, $this->viewer->notifications()->where('type', 'laboratory_state')->count());

        $this->by($this->researcher)->dispatch($draft)->assertStatus(422);
        $this->assertNotContains($this->laboratory->id, collect($this->ask('GET', "/transfer-options?container_id={$b}")->json('data.laboratories'))->pluck('id')->all());
        $this->by($this->analyst)->examine($sent, $a)->assertOk();
        $this->complete($sent)->assertOk();
        $this->custody($a, 'stored', ['storage_place_id' => $this->shelf($this->analyst, $this->laboratory)->id])->assertCreated();
        $this->act('POST', "/containers/{$a}/disposal", ['reason' => 'Finished'])->assertCreated();
        $this->dispatch($this->prepare([$a], ['type' => 'return', 'to_user_id' => $this->researcher->id]))->assertOk();
    }

    public function test_one_in_use_is_archived_and_never_deleted(): void
    {
        $this->ask('DELETE', $this->lab())->assertConflict()->assertJsonPath('code', 'laboratory_in_use');
        [$a] = $this->bottles();
        $this->onTheWay([$a]);
        $state = ['state' => 'archived', 'version' => $this->laboratory->refresh()->version];
        $this->by($this->boss)->ask('PUT', $this->lab('/state'), $state)->assertConflict()->assertJsonPath('code', 'laboratory_in_use');
        $empty = $this->ask('POST', '/laboratories', ['name' => 'By mistake', 'country' => 'BD'])->json('data.id');
        $this->by($this->head)->ask('DELETE', "/laboratories/{$empty}")->assertStatus(404); // works elsewhere only
        $this->by($this->boss)->ask('DELETE', "/laboratories/{$empty}")->assertOk();
        $this->ask('GET', "/laboratories/{$empty}")->assertNotFound();
    }

    public function test_a_logo_is_a_picture_of_the_laboratory(): void
    {
        $this->upload($this->lab('/logo'), ['logo' => UploadedFile::fake()->createWithContent('x.png', '<?php echo 1;')])->assertUnprocessable();
        $this->upload($this->lab('/logo'), ['logo' => UploadedFile::fake()->image('x.png', 300, 200)])->assertOk()->assertJsonPath('data.has_logo', true);
        $this->by($this->viewer)->ask('GET', $this->lab('/logo'))->assertOk();
        $this->ask('DELETE', $this->lab('/logo'))->assertForbidden();
        $this->by($this->boss)->ask('DELETE', $this->lab('/logo'))->assertOk();
        $this->ask('GET', $this->lab('/logo'))->assertNotFound();
    }
}

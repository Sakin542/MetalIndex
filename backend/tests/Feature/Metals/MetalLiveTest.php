<?php

namespace Tests\Feature\Metals;

use App\Enums\OrganizationRole;
use App\Enums\UserRole;
use App\Models\Organization;
use App\Services\Live\LiveChannels;
use Illuminate\Support\Facades\DB;

/** What open pages are told about metals, and who is told. */
class MetalLiveTest extends MetalTestCase
{
    public function test_each_change_is_one_message_without_names_or_values(): void
    {
        $this->listen($mine = $this->channel($this->manager));
        $metal = $this->own();
        $this->ask('PUT', self::METALS."/{$metal['id']}", self::antimony(['version' => 1, 'name_bn' => 'x']))->assertOk();
        $this->by($this->admin)->act('verify', $metal)->assertOk();
        $this->act('archive', $metal)->assertOk();
        $this->ask('PUT', self::METALS."/{$this->id('Pb')}/settings", ['version' => 0, 'is_favourite' => true])->assertOk();
        $this->by($this->manager)->targets([$this->id('Pb')])->assertOk();
        $row = fn (string $kind, int $id, string $type, int $version) => [['kind' => $kind, 'id' => $id, 'type' => $type, 'version' => $version], [$mine]];
        $this->assertSame([
            $row('metal', $metal['id'], 'created', 1), $row('metal', $metal['id'], 'updated', 2), $row('metal', $metal['id'], 'verified', 3), $row('metal', $metal['id'], 'archived', 4),
            $row('settings', $this->id('Pb'), 'updated', 1), $row('targets', $this->project->id, 'updated', $this->version()),
        ], $this->sent());
    }

    public function test_a_custom_metal_is_told_only_inside_its_organization(): void
    {
        $other = Organization::factory()->create();
        $stranger = $this->member(OrganizationRole::Owner, $other)->user;
        $left = $this->newcomer();
        $left->memberships()->where('organization_id', $this->org->id)->delete();
        $suspended = $this->newcomer();
        $suspended->forceFill(['status' => 'suspended'])->save();
        $this->listen($this->channel($this->viewer), $this->channel($stranger, $other->id), $this->channel($stranger), $this->channel($left), $this->channel($suspended), $this->channel($this->manager, 0));
        $this->own();
        $this->assertSame([[$this->channel($this->viewer)]], array_column($this->sent(), 1));
    }

    public function test_a_standard_metal_concerns_everybody_who_is_signed_in(): void
    {
        $other = Organization::factory()->create();
        $stranger = $this->member(OrganizationRole::Owner, $other)->user;
        $platform = $this->user(UserRole::Admin);
        $all = [$this->channel($this->viewer), $this->channel($stranger, $other->id), $this->channel($platform, 0)];
        $this->listen(...$all);
        $id = $this->id('Mo');
        $this->by($platform)->ask('POST', "/metals/{$id}/archive", ['version' => $version = \App\Models\HeavyMetal::query()->findOrFail($id)->version, 'reason' => 'Test'])->assertOk();
        $this->assertSame([[['kind' => 'metal', 'id' => $id, 'type' => 'archived', 'version' => $version + 1], $all]], $this->sent());
    }

    public function test_target_metals_are_told_to_people_who_see_the_project(): void
    {
        $outside = $this->newcomer($this->user(UserRole::Researcher));
        $this->listen($this->channel($this->viewer), $this->channel($outside));
        $this->targets([$this->id('Pb')])->assertOk();
        $this->assertSame([[$this->channel($this->viewer)]], array_column($this->sent(), 1));
    }

    public function test_a_failed_save_sends_nothing(): void
    {
        $metal = $this->own();
        $this->listen($this->channel($this->manager));
        $this->ask('POST', self::METALS, self::antimony())->assertConflict();
        $this->ask('POST', self::METALS, self::antimony(['atomic_number' => 3]))->assertUnprocessable();
        $this->ask('PUT', self::METALS."/{$metal['id']}", self::antimony(['version' => 9, 'name_bn' => 'x']))->assertConflict();
        $this->ask('PUT', self::METALS."/{$metal['id']}", self::antimony(['version' => 1]))->assertOk(); // nothing changed
        DB::beginTransaction();
        \App\Models\HeavyMetal::query()->findOrFail($metal['id']);
        app(\App\Services\Metals\MetalRecorder::class)->save(tap(\App\Models\HeavyMetal::query()->findOrFail($metal['id']))->fill(['name_bn' => 'y']), null, 'updated', 'x', $this->manager);
        DB::rollBack();
        $this->assertSame([], $this->sent());
    }

    /** Not which metal: the message also reaches people who do not see that project. */
    public function test_new_results_limits_and_rules_say_that_the_numbers_changed(): void
    {
        $this->own();
        $this->listen($this->channel($this->viewer));
        $this->results($this->sample(), ['Sb' => 1]);
        $this->assertSame([['kind' => 'usage', 'id' => null, 'version' => null]], array_map(fn (array $m) => array_diff_key($m[0], ['type' => 0]), $this->sent()));
    }

    public function test_only_the_own_channel_can_be_opened(): void
    {
        config(['broadcasting.default' => 'reverb', 'broadcasting.connections.reverb.key' => 'k', 'broadcasting.connections.reverb.secret' => 's', 'broadcasting.connections.reverb.app_id' => '1']);
        $live = new LiveChannels;
        $ask = fn ($user, string $channel) => $live->authorize($user, "private-{$channel}", '1.1') !== null;
        $this->assertSame([true, false, false, false], [$ask($this->viewer, $this->channel($this->viewer)), $ask($this->viewer, $this->channel($this->manager)), $ask($this->viewer, $this->channel($this->viewer, 999)), $ask($this->viewer, $this->channel($this->viewer, 0))]);
        $this->useOrganization(null);
        $this->assertTrue($ask($this->viewer, $this->channel($this->viewer, 0)));
        $this->assertFalse($ask($this->viewer, $this->channel($this->viewer)));
    }

    public function test_after_a_lost_connection_the_list_has_what_was_missed(): void
    {
        $metal = $this->own();
        $this->by($this->viewer)->ask('GET', self::METALS.'/options')->assertJsonFragment(['id' => $metal['id'], 'state' => 'active']);
        $this->by($this->admin)->act('archive', $metal)->assertOk();
        $row = collect($this->by($this->viewer)->ask('GET', self::METALS.'/options')->json('data.metals'))->firstWhere('id', $metal['id']);
        $this->assertSame(['archived', 2], [$row['state'], $row['version']]);
    }
}

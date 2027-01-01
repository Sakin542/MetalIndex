<?php

namespace Tests\Feature\Metals;

use App\Enums\OrganizationRole;
use App\Enums\UserRole;
use App\Models\HeavyMetal;
use App\Models\Organization;
use App\Models\User;

/** Another organization gets 404 and never learns of a metal; a member without the permission gets 403. */
class MetalAccessTest extends MetalTestCase
{
    /** Method and address => what somebody of another organization gets for a metal, group or project of this one. ResearchApiIsolationTest reads the keys. */
    public const ENDPOINTS = [
        'GET organization-metals' => 200, 'GET organization-metals/options' => 200, 'GET organization-metals/elements' => 200, 'GET organization-metals/export' => 200, 'GET metal-groups' => 200,
        'POST organization-metals' => 201, 'PUT organization-metals/order' => 422, 'GET organization-metals/compare' => 404, 'POST metal-groups' => 422,
        'GET organization-metals/{}' => 404, 'PUT organization-metals/{}' => 404, 'DELETE organization-metals/{}' => 404, 'PUT organization-metals/{}/settings' => 404,
        'POST organization-metals/{}/accept' => 404, 'POST organization-metals/{}/verify' => 404, 'POST organization-metals/{}/archive' => 404, 'POST organization-metals/{}/restore' => 404,
        'GET organization-metals/{}/history' => 404, 'GET organization-metals/{}/usage' => 404, 'GET organization-metals/{}/convert' => 404,
        'PUT metal-groups/{}' => 404, 'DELETE metal-groups/{}' => 404, 'GET projects/{}/target-metals' => 404, 'PUT projects/{}/target-metals' => 404,
    ];

    public function test_another_organization_cannot_see_search_choose_or_count(): void
    {
        $metal = $this->own(['name_bn' => 'গোপন', 'reason' => 'Secret reason']);
        $group = $this->ask('POST', '/metal-groups', ['name' => 'Secret group', 'metal_ids' => [$metal['id']]])->assertCreated()->json('data');
        $this->targets([$metal['id']])->assertOk();
        $before = HeavyMetal::query()->findOrFail($metal['id'])->getRawOriginal();
        $ids = ['organization-metals' => $metal['id'], 'metal-groups' => $group['id'], 'projects' => $this->project->id];
        $other = Organization::factory()->create();
        $stranger = $this->member(OrganizationRole::Owner, $other)->user;
        $theirs = $this->inOrganization($other, fn () => \App\Models\Project::factory()->create());
        $this->inOrganization($other, fn () => $theirs->members()->attach($stranger->id, ['member_role' => 'manager']));
        $this->by($stranger);
        foreach (self::ENDPOINTS as $endpoint => $status) {
            [$method, $path] = explode(' ', $endpoint);
            $path = preg_replace_callback('#([a-z-]+)/\{\}#', fn (array $m) => "{$m[1]}/{$ids[$m[1]]}", $path);
            $query = ['GET organization-metals' => '?search=Antimony&in_use=1', 'GET organization-metals/compare' => "?ids[]={$metal['id']}", 'GET organization-metals/{}/convert' => '?value=1&from=mg/L&to=ug/L'][$endpoint] ?? '';
            $body = match ($endpoint) {
                'POST organization-metals', 'PUT organization-metals/{}' => self::antimony(['version' => 1]),
                'PUT organization-metals/order' => ['ids' => [$metal['id']], 'before' => []],
                default => ['version' => 1, 'reason' => 'because', 'name' => 'Mine', 'metal_ids' => [$metal['id']]],
            };
            $answer = $method === 'GET' ? $this->ask('GET', "/{$path}{$query}", [], $other->id) : $this->ask($method, "/{$path}", $body, $other->id);
            $content = $answer->baseResponse instanceof \Symfony\Component\HttpFoundation\StreamedResponse ? $answer->streamedContent() : (string) $answer->getContent();
            $this->assertSame($status, $answer->getStatusCode(), "{$endpoint}: {$content}");
            foreach (['গোপন', 'Secret'] as $secret) {
                $this->assertStringNotContainsString($secret, $content, $endpoint);
                $this->assertStringNotContainsString(trim(json_encode($secret), '"'), $content, $endpoint);
            }
            // They can have the same metal themselves, and are not told that somebody has it.
            $endpoint === 'POST organization-metals' && $this->inOrganization($other, fn () => HeavyMetal::query()->where('symbol', 'Sb')->firstOrFail()->values->each->delete());
        }
        foreach (['target_metals' => [$metal['id']]] as $field => $value) {
            $this->ask('PUT', "/projects/{$theirs->id}", [$field => $value, 'version' => 1], $other->id)->assertUnprocessable();
        }
        $this->ask('GET', "/measurements?metal_id={$metal['id']}", [], $other->id)->assertJsonMissing(['symbol' => 'Sb']);
        $this->assertSame($before, HeavyMetal::query()->findOrFail($metal['id'])->getRawOriginal());
    }

    public function test_each_role_may_do_its_part(): void
    {
        // The target metals belong to the managers of the project; an owner who is not in it does not plan it.
        $may = [
            //                  read propose create accept verify archive settings group targets delete
            'owner' => [200, 201, 201, 200, 200, 200, 200, 201, 403, 200],
            'admin' => [200, 201, 201, 200, 200, 200, 200, 201, 403, 200],
            'manager' => [200, 201, 201, 200, 403, 403, 403, 201, 200, 403],
            'researcher' => [200, 201, 403, 403, 403, 403, 403, 403, 403, 403],
            'analyst' => [200, 201, 403, 403, 403, 403, 403, 403, 403, 403],
            'viewer' => [200, 403, 403, 403, 403, 403, 403, 403, 403, 403],
        ];
        $people = ['owner' => $this->owner->user, 'admin' => $this->admin, 'manager' => $this->manager, 'researcher' => $this->researcher, 'analyst' => $this->analyst, 'viewer' => $this->viewer];
        $elements = [[34, 'Se', 'Selenium'], [23, 'V', 'Vanadium'], [92, 'U', 'Uranium'], [81, 'Tl', 'Thallium'], [50, 'Sn', 'Tin'], [47, 'Ag', 'Silver'], [13, 'Al', 'Aluminium'], [56, 'Ba', 'Barium'], [4, 'Be', 'Beryllium'], [38, 'Sr', 'Strontium'], [22, 'Ti', 'Titanium'], [3, 'Li', 'Lithium'], [5, 'B', 'Boron'], [40, 'Zr', 'Zirconium'], [74, 'W', 'Tungsten']];
        $next = function (array $more = []) use (&$elements) {
            [$number, $symbol, $name] = array_shift($elements);

            return self::antimony(['symbol' => $symbol, 'name' => $name, 'atomic_number' => $number, 'type' => 'metal', 'values' => [], ...$more]);
        };
        $somebody = $this->newcomer();
        foreach ($people as $role => $person) {
            $draft = $this->by($somebody)->ask('POST', self::METALS, $next(['state' => 'draft', 'name_bn' => $role]))->assertCreated()->json('data');
            $this->by($person);
            $proposal = $next(['state' => 'draft']);
            $got = [
                $this->ask('GET', self::METALS."/{$draft['id']}")->status(), ($p = $this->ask('POST', self::METALS, $proposal))->status(),
                ($c = $this->ask('POST', self::METALS, [...$proposal, 'state' => 'active', 'symbol' => 'Sb', 'name' => 'Antimony', 'atomic_number' => 51]))->status(), $this->act('accept', $draft)->status(),
            ];
            // For who could not accept it, somebody did.
            HeavyMetal::query()->findOrFail($draft['id'])->state->value === 'draft' && $this->by($somebody)->act('accept', $draft)->assertOk();
            $this->by($person);
            array_push($got, $this->act('verify', $draft)->status(), $this->act('archive', $draft)->status(), $this->ask('PUT', self::METALS."/{$this->id('Pb')}/settings", ['version' => \App\Models\OrganizationMetal::query()->value('version') ?? 0, 'is_favourite' => $role === 'owner'])->status(),
                $this->ask('POST', '/metal-groups', ['name' => "Group of {$role}", 'metal_ids' => [$this->id('Pb')]])->status(), $this->targets([$this->id('Pb')])->status(), $this->ask('DELETE', self::METALS."/{$draft['id']}", ['version' => HeavyMetal::query()->findOrFail($draft['id'])->version, 'reason' => 'because'])->status());
            $this->assertSame($may[$role], $got, $role);
            foreach ([$p, $c] as $made) {
                $made->status() === 201 && $this->by($this->admin)->ask('DELETE', self::METALS."/{$made->json('data.id')}", ['version' => 1, 'reason' => 'clean up'])->assertOk();
                $elements[] = [$proposal['atomic_number'], $proposal['symbol'], $proposal['name']];
            }
            $elements = array_values(array_unique($elements, SORT_REGULAR));
        }
    }

    public function test_only_the_platform_administrator_changes_a_standard_metal(): void
    {
        $lead = $this->id('Pb');
        $payload = self::antimony(['symbol' => 'Pb', 'name' => 'Lead', 'atomic_number' => 82, 'version' => 2]);
        foreach ([$this->owner->user, $this->admin, $this->manager, $this->viewer] as $person) {
            $this->by($person);
            $this->ask('PUT', "/metals/{$lead}", $payload)->assertForbidden();
            $this->ask('PUT', self::METALS."/{$lead}", $payload)->assertForbidden();
            $this->act('archive', $lead)->assertForbidden();
            $this->act('verify', $lead)->assertForbidden();
            $this->ask('DELETE', self::METALS."/{$lead}")->assertConflict();
        }
        // Not through an organization either.
        $this->by($this->member(OrganizationRole::Owner, user: $this->user(UserRole::Admin))->user)->ask('PUT', self::METALS."/{$lead}", $payload)->assertForbidden();
    }

    public function test_reading_needs_a_membership(): void
    {
        $metal = $this->own();
        $this->by($this->user(UserRole::Researcher))->ask('GET', self::METALS."/{$metal['id']}")->assertNotFound();
        $this->ask('GET', self::METALS)->assertNotFound();
    }

    public function test_numbers_only_count_what_the_person_may_see(): void
    {
        $metal = $this->own();
        $this->targets([$metal['id']])->assertOk();
        $this->results($this->sample(), ['Sb' => 1]);
        $counts = fn (User $who) => array_intersect_key($this->by($who)->ask('GET', self::METALS."/{$metal['id']}")->assertOk()->json('data.counts'), ['projects' => 0, 'results' => 0]);
        $this->assertSame(['projects' => 1, 'results' => 1], $counts($this->viewer));
        $outside = $this->newcomer($this->user(UserRole::Researcher));
        $this->assertSame(['projects' => 0, 'results' => 0], $counts($outside));
        $this->assertSame([], $this->ask('GET', self::METALS."/{$metal['id']}/usage")->json('data.projects'));
    }
}

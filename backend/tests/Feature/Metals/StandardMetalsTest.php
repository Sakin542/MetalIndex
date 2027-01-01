<?php

namespace Tests\Feature\Metals;

use App\Enums\UserRole;
use App\Models\HeavyMetal;
use App\Models\MetalVersion;
use App\Services\Metals\MetalInstaller;
use Illuminate\Support\Facades\DB;
use RuntimeException;

/** The metals that come with MetalIndex: who they are, where their values are from, and that an update never harms them. */
class StandardMetalsTest extends MetalTestCase
{
    /** symbol => atomic number, CAS number, type. Written here apart from the code, from the periodic table and PubChem. */
    private const IDENTITY = [
        'Pb' => [82, '7439-92-1', 'metal'], 'Cd' => [48, '7440-43-9', 'metal'], 'Cr' => [24, '7440-47-3', 'metal'], 'As' => [33, '7440-38-2', 'metalloid'], 'Hg' => [80, '7439-97-6', 'metal'], 'Ni' => [28, '7440-02-0', 'metal'],
        'Cu' => [29, '7440-50-8', 'metal'], 'Zn' => [30, '7440-66-6', 'metal'], 'Fe' => [26, '7439-89-6', 'metal'], 'Mn' => [25, '7439-96-5', 'metal'], 'Co' => [27, '7440-48-4', 'metal'], 'Mo' => [42, '7439-98-7', 'metal'], 'CrVI' => [null, '18540-29-9', 'metal'],
    ];

    /** @return array<string, list<array<string, mixed>>> every row, to compare before and after */
    private function everything(): array
    {
        return array_map(fn (string $t) => DB::table($t)->orderBy('id')->get()->map(fn ($row) => (array) $row)->all(), array_combine($t = ['heavy_metals', 'metal_values', 'metal_versions', 'standard_limits', 'preservation_rules', 'projects'], $t));
    }

    public function test_twelve_metals_and_chromium_vi_are_there_once_with_the_right_identity(): void
    {
        $metals = $this->getJson(self::API.'/metals?per_page=100')->assertOk()->json('data');
        $this->assertEqualsCanonicalizing(array_keys(self::IDENTITY), array_column($metals, 'symbol'));
        foreach ($metals as $metal) {
            $this->assertSame(self::IDENTITY[$metal['symbol']], [$metal['atomic_number'], $metal['cas_number'], $metal['type']], $metal['symbol']);
            $this->assertNotEmpty($metal['name_bn']);
        }
        $six = collect($metals)->firstWhere('symbol', 'CrVI');
        $this->assertSame([true, 'Cr'], [$six['is_form'], $six['parent']['symbol']]);
        $this->assertSame('Metalloid, managed with heavy metals', collect($metals)->firstWhere('symbol', 'As')['type_label']);
    }

    public function test_every_value_names_its_source_and_when_it_was_checked(): void
    {
        foreach (HeavyMetal::query()->with('values')->get() as $metal) {
            foreach ($metal->values as $value) {
                $this->assertNotEmpty($value->source_name, "{$metal->symbol} {$value->key()}");
                $this->assertStringStartsWith('https://', $value->source_url);
                $this->assertNotEmpty($value->source_version, "{$metal->symbol} {$value->key()}");
                $this->assertNotNull($value->checked_on);
                $this->assertNotEmpty($value->checked_by_name);
            }
            $this->assertSame($metal->values->firstWhere('field.value', 'cas_number')->value, $metal->cas_number);
        }
    }

    public function test_a_cancer_group_is_always_about_an_exact_form(): void
    {
        $groups = fn (string $symbol) => HeavyMetal::query()->where('symbol', $symbol)->firstOrFail()->values->where('field.value', 'iarc_group')->pluck('value', 'subject')->all();
        $this->assertSame(['Chromium (VI) compounds' => '1'], $groups('CrVI'));
        $this->assertSame(['Chromium, metallic' => '3', 'Chromium (III) compounds' => '3'], $groups('Cr'));
        $this->assertSame([], $groups('Cu'));
        $this->assertContains('iarc_group', HeavyMetal::query()->where('symbol', 'Cu')->firstOrFail()->missing());
        $this->assertSame(0, DB::table('metal_values')->where('field', 'iarc_group')->where('subject', '')->count());
    }

    public function test_installing_again_changes_nothing(): void
    {
        $before = $this->everything();
        $this->useOrganization(null);
        $this->assertSame([], app(MetalInstaller::class)->run());
        $this->artisan('metalindex:install-metals')->assertSuccessful();
        $this->assertSame($before, $this->everything());
    }

    public function test_what_an_administrator_changed_or_removed_is_never_written_over(): void
    {
        $id = $this->id('Pb');
        $this->by($this->user(UserRole::Admin));
        $now = $this->ask('GET', "/metals/{$id}")->json('data');
        $values = collect($now['values'])->where('field', '!=', 'atomic_number')->map(fn (array $v) => array_intersect_key($v, array_flip(['field', 'subject', 'value', 'note', 'source_name', 'source_url', 'source_version'])));
        $values = $values->where('field', '!=', 'natural_sources')->map(fn (array $v) => $v['field'] === 'atomic_weight' ? [...$v, 'value' => '207.21'] : $v)->values()->all();
        $this->ask('PUT', "/metals/{$id}", [...array_intersect_key($now, array_flip(['symbol', 'name', 'name_bn', 'type', 'atomic_number', 'chemical_group', 'default_units', 'version'])), 'values' => $values, 'reason' => 'Newer table'])->assertOk();
        $before = $this->everything();

        $this->useOrganization(null);
        app(MetalInstaller::class)->run();
        $this->assertSame($before, $this->everything());
        $metal = HeavyMetal::query()->findOrFail($id);
        $this->assertSame(['207.2100', true], [$metal->atomic_mass, in_array('natural_sources', $metal->missing(), true)]);
    }

    public function test_two_entries_that_look_the_same_stop_it_and_are_named(): void
    {
        $this->useOrganization(null);
        DB::table('heavy_metals')->insert(['symbol' => 'Xq', 'name' => 'Plumbum', 'cas_number' => null, 'created_at' => now(), 'updated_at' => now()]);
        DB::table('heavy_metals')->where('symbol', 'Pb')->update(['cas_number' => null]);
        DB::table('heavy_metals')->where('symbol', 'Xq')->update(['cas_number' => '7439-92-1']);
        $before = $this->everything();
        try {
            app(MetalInstaller::class)->run();
            $this->fail('Two metals were taken for one.');
        } catch (RuntimeException $e) {
            $this->assertStringContainsString('Plumbum', $e->getMessage());
            $this->assertStringContainsString('Lead', $e->getMessage());
        }
        $this->assertSame($before, $this->everything());
    }

    public function test_the_history_cannot_be_changed(): void
    {
        $version = MetalVersion::query()->whereNull('organization_id')->firstOrFail();
        $this->useOrganization(null);
        $this->assertThrows(fn () => $version->update(['reason' => 'x']));
        $this->assertThrows(fn () => $version->delete());
        $routes = collect(app('router')->getRoutes())->filter(fn ($r) => str_contains($r->uri(), 'metals/{metal}/history'));
        $this->assertSame([['GET', 'HEAD']], $routes->map->methods()->unique()->values()->all());
    }

    public function test_the_public_page_shows_standard_metals_only(): void
    {
        $own = $this->own();
        $this->app['auth']->forgetGuards();
        $this->app['session']->driver()->flush();
        foreach (['/metals?per_page=100', '/metals?search=Antimony', '/metals?list=custom'] as $path) {
            $this->assertNotContains('Sb', array_column($this->getJson(self::API.$path)->assertOk()->json('data'), 'symbol'));
        }
        $this->getJson(self::API."/metals/{$own['id']}")->assertNotFound();
        $this->getJson(self::API.'/organization-metals')->assertUnauthorized();
        // Nor the name of the person who checked a value.
        $this->assertStringNotContainsString($this->admin->name, $this->getJson(self::API.'/metals?per_page=100')->getContent());
    }

    public function test_only_the_administrator_gets_the_form_of_a_standard_metal(): void
    {
        $this->by($this->manager)->getJson('/api/v1/metals/form')->assertForbidden();
        $this->by($this->user(UserRole::Admin))->getJson('/api/v1/metals/form')->assertOk()->assertJsonCount(118, 'data.elements')->assertJsonCount(4, 'data.sample_types')->assertJsonPath('data.iarc_groups.1.value', '2A');
    }
}

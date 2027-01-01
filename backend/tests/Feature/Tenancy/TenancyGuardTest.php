<?php

namespace Tests\Feature\Tenancy;

use App\Models\Concerns\BelongsToOrganization;
use App\Models\Concerns\BelongsToProject;
use App\Models\User;
use App\Policies\RecordPolicy;
use App\Support\Tenancy\Tenancy;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Routing\Route;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

/**
 * Fails when something new forgets the organization: a table, a foreign key, a route,
 * a cache key, a file or a raw query. What to do then: TENANCY.md.
 */
class TenancyGuardTest extends TestCase
{
    use RefreshDatabase;

    /** Routes that do not work inside an organization, and why. Everything else needs `tenant`. */
    private const WITHOUT_ORGANIZATION = [
        'public' => [
            'health', 'map.places', 'metals.index', 'metals.show', 'standards.index', 'standards.show',
            'auth.register', 'auth.login', 'auth.password.email', 'auth.password.reset', 'auth.verification.verify', 'auth.email.change.confirm',
            'auth.invitations.lookup', 'auth.invitations.accept',
            'attachments.download', // signed; names organization and person and checks both again
        ],
        'own account' => [
            'auth.logout', 'auth.me', 'auth.profile.update', 'auth.password.change', 'auth.verification.send', 'auth.photo.update', 'auth.photo.destroy',
            'auth.email.change', 'auth.email.cancel', 'auth.access', 'auth.login-history', 'auth.devices.index', 'auth.devices.destroy-others',
            'auth.devices.destroy', 'auth.organizations.index', 'auth.organizations.switch', 'auth.invitations.join', 'auth.preferences.show',
            'auth.preferences.update', 'auth.notification-preferences.show', 'auth.notification-preferences.update', 'auth.role-requests.index', 'auth.role-requests.store', 'organizations.logo',
            'live.config', 'live.auth', // a platform administrator has no organization; every channel name checks its own rights
        ],
        'platform administrators' => [
            'metals.store', 'metals.update', 'metals.destroy', 'metals.archive', 'metals.restore', 'metals.history', 'metals.form',
            'users.index', 'users.summary', 'users.export', 'users.show', 'users.update', 'users.role', 'users.activate', 'users.suspend',
            'users.deactivate', 'users.force-logout', 'users.password-reset', 'users.photo',
            'invitations.index', 'invitations.store', 'invitations.resend', 'invitations.cancel',
            'role-requests.index', 'role-requests.approve', 'role-requests.reject', 'roles.index', 'roles.permissions.update', 'roles.reset',
            'activity-logs.index', 'activity-logs.actions', 'activity-logs.export', 'login-history.index',
            'organizations.index', 'organizations.store', 'organizations.suspend', 'organizations.archive', 'organizations.restore',
            'organizations.owner', 'organizations.support-access.store', 'support-access.destroy',
            'system-map-layers.index', 'system-map-layers.update',
        ],
    ];

    /** The scope filters every query of these two traits; look past it only here. */
    private const MAY_BYPASS = ['app/Support/Tenancy/AcrossOrganizations.php', 'app/Support/Tenancy/TenantContext.php'];

    /** @return Collection<string, class-string<Model>> table => model */
    private function models(): Collection
    {
        return collect(File::files(app_path('Models')))
            ->map(fn ($file) => 'App\\Models\\'.$file->getFilenameWithoutExtension())
            ->keyBy(fn (string $class) => (new $class)->getTable());
    }

    private function isTenantModel(string $class): bool
    {
        return in_array(BelongsToOrganization::class, class_uses_recursive($class), true);
    }

    public function test_every_table_with_an_organization_has_a_model_that_uses_the_trait(): void
    {
        $models = $this->models();
        $checked = 0;

        foreach (Schema::getTableListing(schemaQualified: false) as $table) {
            // users.organization_id only remembers the last choice and gives no access.
            if ($table === 'users' || ! Schema::hasColumn($table, 'organization_id')) {
                continue;
            }
            $this->assertTrue($models->has($table), "The table {$table} has organization_id but no model.");
            $this->assertTrue($this->isTenantModel($models[$table]), "{$models[$table]} must use BelongsToOrganization.");

            $column = collect(Schema::getColumns($table))->firstWhere('name', 'organization_id');
            $this->assertSame($models[$table]::tenancy() !== Tenancy::Owned, $column['nullable'], "organization_id of {$table} must be required for Tenancy::Owned, and only then.");
            $this->assertTrue(collect(Schema::getIndexes($table))->contains(fn ($i) => $i['columns'][0] === 'organization_id'), "{$table} needs an index that starts with organization_id.");
            $this->assertNotContains('organization_id', (new $models[$table])->getFillable(), "{$table}: organization_id must not be fillable.");
            $checked++;
        }
        $this->assertGreaterThanOrEqual(30, $checked);
    }

    public function test_every_link_between_tenant_tables_is_checked_by_the_model_and_by_the_database(): void
    {
        $models = $this->models()->filter($this->isTenantModel(...));

        foreach ($models as $table => $class) {
            $declared = array_keys((fn () => $this->tenantParents())->call(new $class));
            $keys = collect(Schema::getForeignKeys($table));

            foreach ($keys->filter(fn ($k) => $models->has($k['foreign_table'])) as $key) {
                $column = collect($key['columns'])->diff(['organization_id'])->last();
                $this->assertContains($column, $declared, "{$class}::tenantParents() must name {$column}.");

                if ($class::tenancy() === Tenancy::Owned && $models[$key['foreign_table']]::tenancy() === Tenancy::Owned) {
                    // Together with organization_id, or with a column that has such a key itself (project_id).
                    $anchors = $keys->filter(fn ($k) => $k['columns'][0] === 'organization_id' && count($k['columns']) === 2)->pluck('columns.1')->push('organization_id');
                    $this->assertTrue(
                        $keys->contains(fn ($k) => count($k['columns']) === 2 && $k['columns'][1] === $column && $anchors->contains($k['columns'][0])),
                        "{$table}.{$column} needs a foreign key together with organization_id.",
                    );
                }
            }
        }
    }

    public function test_every_record_of_a_project_follows_the_access_of_the_project(): void
    {
        $projectTables = ['projects', 'project_user', 'activity_logs']; // the project itself, and lists with rules of their own

        foreach ($this->models() as $table => $class) {
            if (Schema::hasColumn($table, 'project_id') && ! in_array($table, $projectTables, true)) {
                $this->assertContains(BelongsToProject::class, class_uses_recursive($class), "{$class} must use BelongsToProject.");
            }
            if (in_array(BelongsToProject::class, class_uses_recursive($class), true)) {
                $this->assertInstanceOf(RecordPolicy::class, Gate::getPolicyFor($class), "{$class} needs an entry in RecordPolicy.");
            }
        }
    }

    public function test_every_route_is_inside_an_organization_or_listed_with_a_reason(): void
    {
        $listed = array_merge(...array_values(self::WITHOUT_ORGANIZATION));
        $seen = [];

        foreach (app('router')->getRoutes() as $route) {
            /** @var Route $route */
            if (! str_starts_with($route->uri(), 'api/')) {
                $this->assertContains($route->uri(), ['up', 'sanctum/csrf-cookie', '/'], "Unknown route {$route->uri()} outside the API.");

                continue;
            }
            $name = str_replace('api.v1.', '', (string) $route->getName());
            $hasTenant = in_array('tenant', $route->gatherMiddleware(), true);
            $seen[] = $name;

            $this->assertNotSame($hasTenant, in_array($name, $listed, true), "Give the route {$name} ({$route->uri()}) the middleware `tenant`, or list it here with a reason.");
            if ($hasTenant) {
                foreach (['auth:sanctum', 'active', 'verified'] as $needed) {
                    $this->assertContains($needed, $route->gatherMiddleware(), "{$name} needs {$needed}.");
                }
            }
        }
        $this->assertSame([], array_diff($listed, $seen), 'These routes do not exist any more.');
    }

    public function test_nothing_goes_past_the_organization_in_the_code(): void
    {
        $tables = $this->models()->filter($this->isTenantModel(...))->keys()->implode('|');
        $rules = [
            '/readEverything|withoutGlobalScope|newQueryWithoutScope|withoutScope/' => self::MAY_BYPASS,
            "/DB::(table|select|statement|update|delete|insert)\\(\\s*['\"][^'\"]*\\b({$tables})\\b/" => ['app/Support/Tenancy/TenancyCheck.php'],
            "/Rule::(exists|unique)\\(\\s*['\"]({$tables})['\"]/" => ['app/Support/Tenancy/TenantRule.php'],
            "/['\"](exists|unique):({$tables})\\b/" => [],
            '/\b(Cache::|cache\()/' => ['app/Support/Tenancy/TenantCache.php', 'app/Services/Map/Places/NominatimSearch.php'],
            '/\bStorage::/' => ['app/Support/Tenancy/TenantFiles.php', 'app/Support/PrivateImages.php'],
        ];

        foreach (File::allFiles(app_path()) as $file) {
            $path = 'app/'.str_replace('\\', '/', $file->getRelativePathname());
            $code = preg_replace('#/\*.*?\*/|//[^\n]*#s', '', $file->getContents());

            foreach ($rules as $pattern => $allowed) {
                if (! in_array($path, $allowed, true)) {
                    $this->assertDoesNotMatchRegularExpression($pattern, $code, "{$path} goes past the organization.");
                }
            }
        }
    }

    public function test_only_users_themselves_are_exempt(): void
    {
        $this->assertFalse($this->isTenantModel(User::class));
        $this->assertNotContains('organization_id', (new User)->getFillable());
    }
}

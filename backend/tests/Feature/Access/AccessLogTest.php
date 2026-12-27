<?php

namespace Tests\Feature\Access;

use App\Enums\UserRole;
use App\Models\ActivityLog;
use App\Services\Access\ActivityLogger;
use App\Support\Csv;
use Illuminate\Support\Facades\Route;
use PHPUnit\Framework\Attributes\DataProvider;

class AccessLogTest extends AccessTestCase
{
    public function test_the_log_is_filtered_by_user_action_and_date(): void
    {
        $admin = $this->signIn();
        $other = $this->user(UserRole::Admin, ['name' => 'Olga Other']);
        $log = app(ActivityLogger::class);
        $this->travelTo('2026-03-10 23:30:00', fn () => $log->log('users', 'suspended', 'Old entry', $other, actor: $admin));
        $log->log('users', 'activated', 'New entry', $admin, actor: $other);

        $entries = fn (string $query) => $this->getJson(self::API."/activity-logs?{$query}")->assertOk()->json('data.*.description');

        $this->assertSame(['New entry', 'Old entry'], $entries(''));
        $this->assertSame(['New entry'], $entries('user=olga'));
        $this->assertSame(['Old entry'], $entries("subject_user_id={$other->id}"));
        $this->assertSame(['Old entry'], $entries('action=suspended'));
        $this->assertSame(['Old entry'], $entries('from=2026-03-10&to=2026-03-10'));
        $this->getJson(self::API.'/activity-logs?from=2026-03-10&to=2026-03-01')->assertUnprocessable();
        $this->getJson(self::API.'/activity-logs/actions')->assertJsonPath('data', ['activated', 'suspended']);
    }

    public function test_entries_cannot_be_changed_or_deleted(): void
    {
        $entry = app(ActivityLogger::class)->log('users', 'suspended', 'Entry');

        foreach ([fn () => $entry->update(['description' => 'x']), fn () => $entry->delete()] as $attempt) {
            try {
                $attempt();
                $this->fail('An activity log entry was changed.');
            } catch (\App\Exceptions\ImmutableRecordException) {
                $this->assertSame('Entry', ActivityLog::query()->sole()->description);
            }
        }

        $writable = collect(Route::getRoutes()->getRoutes())
            ->filter(fn ($route) => str_contains($route->uri(), 'activity-logs') || str_ends_with($route->uri(), 'v1/login-history'))
            ->filter(fn ($route) => array_diff($route->methods(), ['GET', 'HEAD']) !== []);
        $this->assertCount(0, $writable);
    }

    public function test_exports_are_logged_and_safe_for_spreadsheets(): void
    {
        $this->signIn();
        $this->user(attributes: ['name' => '=HYPERLINK("http://evil")', 'affiliation' => '@SUM(A1)', 'department' => 'Geo, "Soil"']);

        $response = $this->get(self::API.'/users/export?role=viewer')->assertOk()->assertHeader('Content-Type', 'text/csv; charset=UTF-8');
        $lines = explode("\n", trim(substr($response->streamedContent(), 3)));
        $row = str_getcsv($lines[1], escape: '');

        $this->assertCount(2, $lines);
        $this->assertSame(['\'=HYPERLINK("http://evil")', "'@SUM(A1)", 'Geo, "Soil"'], [$row[1], $row[4], $row[5]]);
        $this->assertSame(['rows' => 1, 'filters' => ['role' => 'viewer']], $this->lastLog('users_exported')->new_values);

        $csv = $this->get(self::API.'/activity-logs/export')->assertOk()->streamedContent();
        $this->assertStringContainsString('users_exported', $csv);
        $this->lastLog('activity_log_exported');
    }

    /** @return array<string, array{string, bool}> */
    public static function cells(): array
    {
        return [
            'equals' => ['=1+1', true], 'plus' => ['+1', true], 'minus' => ['-1+1', true], 'negative number' => ['-23.7104123', false], 'number and more' => ["-1\n=1", true], 'at' => ['@x', true],
            'tab' => ["\t=1", true], 'space' => [' =1', true], 'newline' => ["\n=1", true], 'invalid utf-8' => ["=\xB1", true],
            'text' => ['Lead (Pb)', false], 'email' => ['a@b.org', false], 'empty' => ['', false],
        ];
    }

    #[DataProvider('cells')]
    public function test_formula_cells_become_text(string $value, bool $escaped): void
    {
        $this->assertSame($escaped ? "'".$value : $value, Csv::cell($value));
    }

    public function test_failed_logins_are_visible_to_administrators(): void
    {
        $this->fromSpa()->postJson(self::API.'/auth/login', ['email' => 'ghost@lab.org', 'password' => 'secret-guess']);
        $this->signIn();

        $this->getJson(self::API.'/login-history?result=failed&user=ghost')->assertOk()->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.user', null)->assertDontSee('secret-guess');
        $this->getJson(self::API.'/users/summary')->assertOk()->assertJsonPath('data.failed_logins_24h', 1)
            ->assertJsonPath('data.users.by_role.admin', 1)->assertJsonPath('data.users.by_status.active', 1);
    }
}

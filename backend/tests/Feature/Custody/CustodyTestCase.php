<?php

namespace Tests\Feature\Custody;

use App\Enums\OrganizationRole;
use App\Enums\UserRole;
use App\Models\HeavyMetal;
use App\Models\Laboratory;
use App\Models\OrganizationMember;
use App\Models\ProjectMember;
use App\Models\StoragePlace;
use App\Models\User;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Str;
use Illuminate\Testing\TestResponse;
use Tests\Feature\Tracking\TrackingTestCase;

abstract class CustodyTestCase extends TrackingTestCase
{
    protected Laboratory $laboratory;

    /** The analyst works in the laboratory, and is not part of the project. */
    protected function setUp(): void
    {
        parent::setUp();
        $this->travelTo(Carbon::parse('2026-06-14 10:00', 'UTC')->setTimezone(config('app.timezone'))); // on the day of the collection: no gap yet
        ProjectMember::query()->where('user_id', $this->analyst->id)->delete();
        $this->laboratory = $this->inLaboratory($this->analyst);
    }

    /** Bottles of half a litre. @return list<int> */
    protected function bottles(int $count = 1, array $values = []): array
    {
        return parent::bottles($count, ['containers' => array_fill(0, $count, ['type' => 'hdpe_bottle', 'amount' => 500, 'unit' => 'mL']), ...$values]);
    }

    protected function setting(string $key, mixed $value): void
    {
        $this->org->settings()->updateOrCreate(['key' => $key], ['value' => $value]);
        Cache::flush();
        $this->fresh();
    }

    protected function owner(): User
    {
        return User::query()->whereIn('id', OrganizationMember::query()->select('user_id')->where('role', OrganizationRole::Owner))->firstOr(function () {
            $user = $this->user(UserRole::Admin);
            $this->member(OrganizationRole::Owner, user: $user);

            return $user;
        });
    }

    protected function another(UserRole $role): User
    {
        return $this->newcomer($this->user($role));
    }

    /** @param  array<string, mixed>  $values */
    protected function upload(string $path, array $values): TestResponse
    {
        return $this->post(self::API.$path, $values, ['X-Organization-Id' => $this->org->id, 'Accept' => 'application/json']);
    }

    /** @param  array<string, mixed>  $values */
    protected function act(string $method, string $path, array $values = [], ?string $key = null): TestResponse
    {
        return $this->ask($method, $path, ['request_key' => $key ?? (string) Str::uuid(), ...$values]);
    }

    /** @return array<string, mixed> */
    protected function signed(string $name = 'R. Researcher'): array
    {
        return ['signature' => ['printed_name' => $name, 'method' => 'typed', 'consent' => true]];
    }

    /** A draft by who is signed in. @param  list<int>  $containers  @param  array<string, mixed>  $values  @return array<string, mixed> */
    protected function prepare(array $containers, array $values = []): array
    {
        return $this->act('POST', '/transfers', ['type' => 'laboratory', 'to_laboratory_id' => $this->laboratory->id, 'metal_ids' => [], 'containers' => array_map(fn (int $id) => ['id' => $id], $containers), ...$values])->assertCreated()->json('data');
    }

    /** @param  array<string, mixed>  $transfer  @param  array<string, mixed>  $values */
    protected function dispatch(array $transfer, array $values = [], ?string $key = null): TestResponse
    {
        return $this->act('POST', "/transfers/{$transfer['id']}/send", [...$this->signed(), 'version' => $transfer['version'], 'warning_reason' => 'Checked by hand', ...$values], $key);
    }

    /** From the collector, sent. @param  list<int>  $containers  @param  array<string, mixed>  $values  @return array<string, mixed> */
    protected function onTheWay(array $containers, array $values = []): array
    {
        return $this->by($this->researcher)->dispatch($this->prepare($containers, $values))->assertOk()->json('data');
    }

    /** What an analyst answers when all is well. @return array<string, mixed> */
    protected static function fine(): array
    {
        return ['condition' => 'good', 'seal_state' => 'none', 'label_readable' => true, 'amount_enough' => true, 'container_correct' => true, 'preservation_ok' => true, 'result' => 'accepted'];
    }

    /** Scans and checks by who is signed in. @param  array<string, mixed>  $values */
    protected function examine(array $transfer, int $container, array $values = []): TestResponse
    {
        $this->ask('POST', "/transfers/{$transfer['id']}/scans", ['code' => $this->code($container)->code])->assertOk();

        return $this->ask('PUT', "/transfers/{$transfer['id']}/items", ['containers' => [$container], ...self::fine(), ...$values]);
    }

    protected function complete(array $transfer, array $values = [], ?string $key = null): TestResponse
    {
        $version = $this->ask('GET', "/transfers/{$transfer['id']}")->json('data.version');

        return $this->act('POST', "/transfers/{$transfer['id']}/receive", [...$this->signed('A. Analyst'), 'version' => $version, ...$values], $key);
    }

    /** Sent and received by the laboratory; the analyst has them and is signed in. @param  list<int>  $containers  @return array<string, mixed> */
    protected function delivered(array $containers): array
    {
        $transfer = $this->onTheWay($containers);
        $this->by($this->analyst);
        foreach ($containers as $id) {
            $this->examine($transfer, $id)->assertOk();
        }

        return $this->complete($transfer)->assertOk()->json('data');
    }

    /** @param  array<string, mixed>  $values */
    protected function shelf(User $responsible, ?Laboratory $laboratory = null, array $values = []): StoragePlace
    {
        $n = StoragePlace::query()->count() + 1;

        return StoragePlace::query()->create(['laboratory_id' => $laboratory?->id, 'kind' => 'shelf', 'code' => "SH-{$n}", 'name' => "Shelf {$n}", 'path' => "Shelf {$n}", 'responsible_id' => $responsible->id, ...$values]);
    }

    protected function metal(string $symbol = 'Pb', string $name = 'Lead'): int
    {
        return HeavyMetal::query()->where('symbol', $symbol)->value('id') ?? HeavyMetal::factory()->create(['symbol' => $symbol, 'name' => $name])->id;
    }

    protected function sampleStatus(int $container): string
    {
        return $this->box1($container)->sample()->withTrashed()->value('status')->value;
    }

    /** @return list<string> Kinds of the entries of a container, in order */
    protected function entries(int $container): array
    {
        return $this->box1($container)->custodyEvents()->reorder()->orderBy('sequence')->get()->map(fn ($e) => $e->type->value)->all();
    }
}

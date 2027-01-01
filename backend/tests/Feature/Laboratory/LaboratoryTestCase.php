<?php

namespace Tests\Feature\Laboratory;

use App\Enums\LaboratoryRole;
use App\Enums\OrganizationRole;
use App\Enums\UserRole;
use App\Events\LaboratoryChanged;
use App\Models\AnalyticalMethod;
use App\Models\HeavyMetal;
use App\Models\Instrument;
use App\Models\Laboratory;
use App\Models\LaboratoryMember;
use App\Models\User;
use App\Services\Laboratory\MethodInstaller;
use App\Services\Live\LiveChannels;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Tests\Feature\Custody\CustodyTestCase;

/**
 * It is 14 June 2026, 16:00 in Dhaka. The laboratory has its analyst, a manager (head), a quality
 * person and somebody who only reads; the boss is an admin of the organization.
 */
abstract class LaboratoryTestCase extends CustodyTestCase
{
    protected User $boss;

    protected User $head;

    protected User $quality;

    protected User $reader;

    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake('local');
        $this->boss = $this->newcomer($this->user(UserRole::ProjectManager), OrganizationRole::Admin);
        $this->head = $this->joins(LaboratoryRole::Manager);
        $this->quality = $this->joins(LaboratoryRole::Quality);
        $this->reader = $this->joins(LaboratoryRole::ReadOnly);
        $this->fresh();
        $this->by($this->boss);
    }

    protected function joins(LaboratoryRole $role, UserRole $platform = UserRole::LabAnalyst, ?Laboratory $laboratory = null): User
    {
        $user = $this->another($platform);
        LaboratoryMember::query()->create(['laboratory_id' => ($laboratory ?? $this->laboratory)->id, 'user_id' => $user->id, 'role' => $role]);

        return $user;
    }

    protected function memberId(User $user): int
    {
        return LaboratoryMember::query()->where('laboratory_id', $this->laboratory->id)->where('open_user_id', $user->id)->value('id');
    }

    protected function lab(string $path = ''): string
    {
        return "/laboratories/{$this->laboratory->id}{$path}";
    }

    protected function id(string $symbol): int
    {
        return HeavyMetal::query()->where('symbol', $symbol)->firstOrFail()->id;
    }

    protected static function key(): string
    {
        return (string) Str::uuid();
    }

    protected static function pdf(string $name = 'file.pdf', string $text = 'one'): UploadedFile
    {
        return UploadedFile::fake()->createWithContent($name, "%PDF-1.4\n% {$text}\n%%EOF");
    }

    /** As the laboratory manager. @param  array<string, mixed>  $values */
    protected function instrument(array $values = []): Instrument
    {
        static $n = 0;
        $id = $this->by($this->head)->ask('POST', $this->lab('/instruments'), ['name' => 'Spectrometer', 'instrument_type' => 'ICP-MS', 'manufacturer' => 'Maker', 'serial_number' => 'SN-'.++$n, ...$values])->assertCreated()->json('data.id');

        return Instrument::query()->findOrFail($id);
    }

    /** The published methods, as they are installed. */
    protected function catalogue(string $code): int
    {
        $this->useOrganization(null);
        app(MethodInstaller::class)->run();
        $this->useOrganization($this->org);

        return AnalyticalMethod::query()->where('method_code', $code)->firstOrFail()->id;
    }

    /** A draft by the analyst. @param  list<string>  $metals  @param  array<string, mixed>  $values  @return array<string, mixed> The method */
    protected function draftMethod(array $metals = ['Pb'], array $values = []): array
    {
        static $n = 0;

        return $this->by($this->analyst)->act('POST', $this->lab('/methods'), ['code' => 'LM-'.++$n, 'name' => 'Lead by ICP-MS', 'technique' => 'ICP-MS', 'metal_ids' => array_map($this->id(...), $metals), 'sample_types' => ['groundwater'], ...$values])->assertCreated()->json('data');
    }

    /** Written by the analyst, approved by the quality person. @param  list<string>  $metals  @param  array<string, mixed>  $values  @param  list<array<string, mixed>>  $performance  @return array<string, mixed> */
    protected function approvedMethod(array $metals = ['Pb'], array $values = [], array $performance = []): array
    {
        $method = $this->draftMethod($metals, $values);
        $version = "/method-versions/{$method['versions'][0]['id']}";
        if ($performance !== []) {
            $method = $this->ask('PUT', "{$version}/performances", ['version' => $method['versions'][0]['version'], 'rows' => $performance])->assertOk()->json('data');
        }
        $method = $this->ask('POST', "{$version}/submit", ['version' => $method['versions'][0]['version']])->assertOk()->json('data');

        return $this->by($this->quality)->ask('POST', "{$version}/approve", ['version' => $method['versions'][0]['version']])->assertOk()->json('data');
    }

    /** By the laboratory manager. @param  array<string, mixed>  $values */
    protected function authorizes(User $person, int $method, array $values = []): int
    {
        return $this->by($this->head)->act('POST', $this->lab('/authorizations'), ['laboratory_member_id' => $this->memberId($person), 'laboratory_method_id' => $method, 'sample_types' => ['groundwater'], 'work' => ['analyse'], 'valid_from' => '2026-06-01', ...$values])->assertCreated()->json('data.id');
    }

    /** People with an open page. */
    protected function hear(User ...$people): void
    {
        Event::fake([LaboratoryChanged::class]);
        $this->app->instance(LiveChannels::class, new class(array_map(fn (User $u) => $u->id, $people)) extends LiveChannels
        {
            /** @param  array<int, int>  $ids */
            public function __construct(private readonly array $ids) {}

            protected function listening(string $prefix): array
            {
                return str_starts_with($prefix, 'laboratory.') ? $this->ids : [];
            }
        });
    }

    /** @return list<array{array<string, mixed>, list<int>}> message and people */
    protected function heard(): array
    {
        return Event::dispatched(LaboratoryChanged::class)->map(fn (array $args) => [$args[0]->broadcastWith(), array_map(fn ($c) => (int) substr(strrchr((string) $c, '.'), 1), $args[0]->broadcastOn())])->values()->all();
    }
}

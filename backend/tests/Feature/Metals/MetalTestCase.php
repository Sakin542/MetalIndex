<?php

namespace Tests\Feature\Metals;

use App\Enums\OrganizationRole;
use App\Events\MetalsChanged;
use App\Models\HeavyMetal;
use App\Models\User;
use App\Services\Live\LiveChannels;
use Illuminate\Support\Facades\Event;
use Illuminate\Testing\TestResponse;
use Tests\Feature\Projects\ProjectTestCase;

/** The standard metals with their sources, a river study and its people, and an organization administrator who is not in it. */
abstract class MetalTestCase extends ProjectTestCase
{
    use MetalPayload;

    protected const METALS = '/organization-metals';

    protected User $admin;

    protected function setUp(): void
    {
        parent::setUp();
        $this->admin = $this->newcomer(role: OrganizationRole::Admin);
        $this->actAs($this->manager);
    }

    protected function by(User $user): static
    {
        $this->actAs($user);

        return $this;
    }

    protected function id(string $symbol): int
    {
        return HeavyMetal::query()->where('symbol', $symbol)->where('state', '!=', 'archived')->firstOrFail()->id;
    }

    /** Added by the project manager. @param  array<string, mixed>  $values  @return array<string, mixed> */
    protected function own(array $values = []): array
    {
        return $this->by($this->manager)->ask('POST', self::METALS, self::antimony($values))->assertCreated()->json('data');
    }

    /** @param  array<string, mixed>|int  $metal  @param  array<string, mixed>  $values */
    protected function act(string $action, array|int $metal, array $values = []): TestResponse
    {
        $id = is_array($metal) ? $metal['id'] : $metal;

        return $this->ask('POST', self::METALS."/{$id}/{$action}", ['version' => HeavyMetal::query()->findOrFail($id)->version, 'reason' => 'Because of the test', ...$values]);
    }

    /** @param  list<int>  $ids */
    protected function targets(array $ids, array $more = []): TestResponse
    {
        return $this->ask('PUT', "{$this->path}/target-metals", ['metal_ids' => $ids, 'version' => $this->version(), ...$more]);
    }

    /** These channels have an open page. */
    protected function listen(string ...$channels): void
    {
        Event::fake([MetalsChanged::class]);
        $this->app->instance(LiveChannels::class, new class($channels) extends LiveChannels
        {
            /** @param  array<int, string>  $names */
            public function __construct(private readonly array $names) {}

            protected function open(string $prefix): array
            {
                return array_values(array_filter($this->names, fn (string $name) => str_starts_with($name, $prefix)));
            }
        });
    }

    protected function channel(User $user, ?int $organization = null): string
    {
        return 'metals.'.($organization ?? $this->org->id).".{$user->id}";
    }

    /** @return list<array{array<string, mixed>, list<string>}> message and channels */
    protected function sent(): array
    {
        return Event::dispatched(MetalsChanged::class)->map(fn (array $args) => [$args[0]->broadcastWith(), array_map(fn ($c) => substr((string) $c, strlen('private-')), $args[0]->broadcastOn())])->all();
    }
}

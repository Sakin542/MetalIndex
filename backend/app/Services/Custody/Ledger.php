<?php

namespace App\Services\Custody;

use App\Enums\CustodyCondition;
use App\Enums\CustodyEventType as Type;
use App\Enums\CustodyProblemKind as Kind;
use App\Enums\CustodyState;
use App\Exceptions\ApiException;
use App\Models\CustodyEvent;
use App\Models\CustodyProblem;
use App\Models\Project;
use App\Models\Sample;
use App\Models\SampleContainer;
use App\Models\User;
use App\Services\Projects\ProjectTransaction;
use App\Services\Research\Notifier;
use App\Services\Samples\SampleStatuses;
use App\Services\Tracking\TrackingLive;
use App\Support\Custody\CustodyChain;
use App\Support\Custody\CustodyRules;
use App\Support\Custody\SampleState;
use App\Support\Tenancy\TenantContext;
use App\Support\Tracking\ContainerFilter;
use Closure;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

/**
 * The only place that writes custody events. An action runs in run(): the project is locked,
 * its events are written, and at the end the status of the samples, the open pages and the
 * people who must know follow, all in the same transaction. One object for the whole request.
 */
class Ledger
{
    /** Longer than this between the phone and the server is written down as well. */
    private const CLOCK_SECONDS = 60;

    private int $depth = 0;

    private ?User $actor = null;

    /** Samples of the running action. @var array<int, true> */
    private array $samples = [];

    private ?string $reason = null;

    /** @var array{type: string, id: ?int, version: int, sample: ?int}|null */
    private ?array $about = null;

    private int $newest = 0;

    private ?int $gapHours = null;

    /** To tell about a problem, by project. @var array<int, Collection<int, User>> */
    private array $managers = [];

    /** For people, sent together at the end. @var list<array{user: User, kind: string, title: string, what: string, text: string, path: string}> */
    private array $messages = [];

    private bool $together = false;

    public function __construct(private readonly SampleStatuses $statuses, private readonly TrackingLive $live, private readonly Notifier $notifier) {}

    /**
     * @template T
     *
     * @param  ?User  $actor  NULL: the watcher, which only writes problems
     * @param  Closure(Project): T  $work
     * @return T
     */
    public function run(?User $actor, int $projectId, Closure $work): mixed
    {
        return ProjectTransaction::locked($projectId, fn (Project $project) => $this->within($actor, $project, fn () => $work($project)));
    }

    /**
     * The same when the caller has locked the project already.
     *
     * @template T
     *
     * @param  Closure(): T  $work
     * @return T
     */
    public function within(?User $actor, Project $project, Closure $work): mixed
    {
        $waiting = count($this->messages);
        $this->depth++;
        $this->actor = $actor;
        try {
            return TenantContext::current()->rememberParents(function () use ($work, $actor, $project) {
                $result = $work();
                $this->depth === 1 && $this->settle($actor, $project);

                return $result;
            });
        } catch (\Throwable $e) {
            $this->messages = array_slice($this->messages, 0, $waiting);
            $this->clear();
            throw $e;
        } finally {
            $this->depth--;
        }
    }

    /**
     * Several actions that count as one: open pages get one message, and so does each person.
     *
     * @template T
     *
     * @param  Closure(): T  $work
     * @return T
     */
    public function together(Closure $work): mixed
    {
        if ($this->together) {
            return $work();
        }
        $this->together = true;
        try {
            return $this->live->group(function () use ($work) {
                $result = $work();
                DB::transaction($this->deliver(...));

                return $result;
            });
        } finally {
            $this->together = false;
            $this->messages = [];
        }
    }

    /** Whether this action was sent before: pressing twice is done once. */
    public static function repeated(User $actor, string $key): bool
    {
        return CustodyEvent::query()->whereLike('request_key', "{$actor->id}:{$key}:%")->exists();
    }

    public static function key(User $actor, string $key, int $container): string
    {
        return "{$actor->id}:{$key}:{$container}";
    }

    /** Freshly read and locked, in the order of the request. @param  list<int>  $ids  @return Collection<int, SampleContainer> */
    public function lock(array $ids): Collection
    {
        $rows = SampleContainer::query()->whereKey($ids)->orderBy('id')->lockForUpdate()->get()->load(['sample', 'openTransfer', 'holder:id,name', 'place'])->keyBy('id');

        return new Collection(array_map(fn (int $id) => $rows[$id] ?? throw ApiException::conflict('A container was removed. Load the page again.'), array_values($ids)));
    }

    /**
     * One entry. With corrects_id it corrects an older one; with is_late it only belongs to the
     * history, because something newer was written down before it arrived.
     *
     * @param  SampleContainer  $container  From lock(), or one that this action made
     * @param  array<string, mixed>  $values  Columns of custody_events
     */
    public function write(User $actor, SampleContainer $container, Type $type, array $values = []): CustodyEvent
    {
        $now = self::state($container);
        $changes = ! ($values['is_late'] ?? false) && ($values['corrects_id'] ?? null) === null;
        if ($changes && ($why = CustodyRules::refuse($type, $now, $container->openTransfer?->number)) !== null) {
            throw new ApiException($why, 409, errorCode: 'custody_not_allowed');
        }
        $device = isset($values['device_at']) ? Carbon::parse($values['device_at']) : null;
        $event = (new CustodyEvent)->fill([...$values, 'type' => $type, 'user_id' => $actor->id, 'occurred_at' => $values['occurred_at'] ?? now(), 'device_at' => $device !== null && abs($device->diffInSeconds(now())) > self::CLOCK_SECONDS ? $device : null,
            'project_id' => $container->sample->project_id, 'sample_id' => $container->sample_id, 'sample_container_id' => $container->id,
            'sequence' => $container->custody_sequence + 1, 'previous_fingerprint' => $container->custody_fingerprint]);
        $after = $changes ? CustodyRules::apply($now, $event->getAttributes()) : $now;
        $holder = fn (array $state) => [$state['holder_id'], $state['storage_place_id'], $state['outside_holder']];
        if ($changes && $holder($now) !== $holder($after)) {
            $event->fill(['previous_holder_id' => $now['holder_id'], 'from_storage_place_id' => $now['storage_place_id'], 'from_outside' => $now['outside_holder'], 'to_user_id' => $after['holder_id'], 'storage_place_id' => $after['storage_place_id'], 'outside_holder' => $after['outside_holder']]);
        }
        $event->setCreatedAt(now());
        // The numbers as the database keeps them: the fingerprint is of what is stored.
        $event->setRawAttributes([...CustodyChain::exact($event->getAttributes()), 'organization_id' => TenantContext::current()->requireId(self::class)]);
        $event->fingerprint = CustodyChain::fingerprint($event->getAttributes());
        $before = $container->last_event_at;
        $event->save();
        if ($event->corrects_id !== null) {
            $after = CustodyRules::replay($container->custodyEvents()->toBase()->get()->map(fn (object $e) => (array) $e)->all());
        }
        // The rules work with the columns as they are stored: this text is a time in UTC.
        $after['last_event_at'] = $after['last_event_at'] === null ? null : Carbon::parse($after['last_event_at'], 'UTC');
        $container->forceFill([...$after, 'last_event_id' => $event->id, 'custody_sequence' => $event->sequence, 'custody_fingerprint' => $event->fingerprint])->save();
        $container->unsetRelation('openTransfer')->unsetRelation('holder')->unsetRelation('place');
        $this->samples[$container->sample_id] = true;
        $this->newest = max($this->newest, $event->id);
        $changes && $this->look($container, $event, $before, $now);

        return $event;
    }

    /** What is worked out from the events, as it is now. @return array<string, mixed> */
    private static function state(SampleContainer $c): array
    {
        return array_intersect_key($c->getAttributes(), CustodyRules::START) + CustodyRules::START;
    }

    /** What a new entry shows by itself. @param  array<string, mixed>  $was */
    private function look(SampleContainer $c, CustodyEvent $event, ?Carbon $before, array $was): void
    {
        $what = self::name($c);
        if ($event->condition?->isProblem()) {
            $this->problem($event->condition === CustodyCondition::SealBroken ? Kind::BrokenSeal : Kind::Condition, "{$event->condition->label()}. {$event->note}", "event:{$event->id}", $c);
        }
        if ($before === null || $event->source === 'existing') {
            return;
        }
        if ($event->happenedAt()->lt($before)) {
            $this->problem(Kind::TimeOrder, "\"{$event->type->label()}\" of {$what} happened before the entry it follows.", "order:{$event->id}", $c);
        }
        $hours = $this->gapHours ??= ContainerFilter::gapHours();
        if (self::isWatched($was) && $before->diffInHours($event->occurred_at) > $hours) {
            $this->problem(Kind::Gap, "Nothing was written down for more than {$hours} hours after {$before->copy()->utc()->format('Y-m-d H:i')} UTC.", self::gapKey($c, $before), $c);
        }
    }

    /** A person outside a laboratory has it. In storage and in a laboratory it may stay without a new entry. @param  array<string, mixed>  $state */
    private static function isWatched(array $state): bool
    {
        return $state['custody_state'] === CustodyState::Held->value;
    }

    /** The same for a gap that is still open and for the entry that ends it. */
    public static function gapKey(SampleContainer $c, Carbon $since): string
    {
        return "gap:{$c->id}:{$since->timestamp}";
    }

    /** Written down once for each key. The managers of the project are told. */
    public function problem(Kind $kind, string $detail, string $key, ?SampleContainer $c = null, ?int $transferId = null, ?int $projectId = null): void
    {
        if (CustodyProblem::query()->where('found_key', $key)->exists()) {
            return;
        }
        $projectId ??= $c->sample->project_id;
        CustodyProblem::query()->create(['project_id' => $projectId, 'sample_id' => $c?->sample_id, 'sample_container_id' => $c?->id, 'sample_transfer_id' => $transferId ?? $c?->open_transfer_id, 'kind' => $kind, 'detail' => mb_substr($detail, 0, 500), 'found_key' => $key]);
        $this->managers[$projectId] ??= Project::query()->withTrashed()->findOrFail($projectId)->activeManagers()->whereKeyNot($this->actor?->id)->get();
        foreach ($this->managers[$projectId] as $manager) {
            $this->tell($manager, 'container_problem', "Custody problem: {$kind->label()}", $c === null ? 'Transfer' : self::name($c), $detail, $c === null ? "/dashboard/custody/transfers/{$transferId}" : "/dashboard/samples/{$c->sample_id}?tab=custody");
        }
    }

    public static function name(SampleContainer $c): string
    {
        return "Container {$c->number} of {$c->sample->sample_code}";
    }

    public function tell(User $user, string $kind, string $title, string $what, string $text, string $path): void
    {
        $this->messages[] = compact('user', 'kind', 'title', 'what', 'text', 'path');
    }

    /** What the open pages hear instead of one message for each sample: a transfer, a storage place. $sample: whoever sees it hears it too, also when no custody event is written. */
    public function about(string $type, ?int $id, int $version, ?int $sample = null): void
    {
        $this->about = compact('type', 'id', 'version', 'sample');
    }

    /** Why a sample gets a status that needs a reason. */
    public function because(?string $reason): void
    {
        $this->reason = $reason;
    }

    private function settle(?User $actor, Project $project): void
    {
        $samples = Sample::query()->withTrashed()->whereKey(array_keys($this->samples))->with(['containers.openTransfer'])->get();
        foreach ($samples as $sample) {
            $status = SampleState::of($sample, $sample->containers);
            $status === null || $this->statuses->follow($sample, $status, $actor, $this->reason ?? ($status->needsReason() ? SampleState::summary($sample, $sample->containers) : null));
        }
        if ($this->about !== null) {
            $this->live->note($project->id, $this->about['type'], $this->about['id'], $this->about['version'], samples: array_values(array_unique(array_filter([...array_keys($this->samples), $this->about['sample']]))));
        } else {
            foreach (array_keys($this->samples) as $id) {
                $this->live->note($project->id, 'custody', $id, $this->newest, samples: [$id]);
            }
        }
        $people = array_values(array_unique(array_map(fn (array $m) => $m['user']->id, $this->messages)));
        $people === [] || $this->live->note($project->id, 'notice', null, TrackingLive::now(), $people);
        $this->clear();
        $this->together || $this->deliver();
    }

    private function clear(): void
    {
        $this->samples = [];
        $this->reason = $this->about = null;
        $this->newest = 0;
        $this->gapHours = null;
        $this->managers = [];
    }

    /** One message for each person, kind and title, however many containers it is about. */
    private function deliver(): void
    {
        foreach (collect($this->messages)->groupBy(fn (array $m) => "{$m['user']->id}|{$m['kind']}|{$m['title']}") as $some) {
            $m = $some->first();
            $more = $some->count() - 1;
            $this->notifier->send($m['user'], $m['kind'], $m['title'], $m['what'].($more === 0 ? '' : " and {$more} more").": {$m['text']}", $m['path']);
        }
        $this->messages = [];
    }
}

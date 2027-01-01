<?php

namespace App\Services\Tracking;

use App\Exceptions\ApiException;
use App\Models\CheckList;
use App\Models\CheckListItem;
use App\Models\Project;
use App\Models\SampleContainer;
use App\Models\StoragePlace;
use App\Models\User;
use App\Services\Access\ActivityLogger;
use App\Services\Custody\CustodyAccess;
use App\Services\Custody\StorageService;
use App\Services\Projects\ProjectHistory;
use App\Services\Projects\ProjectTransaction;
use App\Support\Tracking\ContainerFilter;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/** Lists that several people scan into at the same time. The row of the project is locked for each scan, and the database has each container once. */
class CheckLists
{
    public const CHECK = 'check';

    public const BATCH = 'batch';

    /** Containers of a batch list: as many as one action can take. */
    public const MAX_BATCH = 200;

    public function __construct(private readonly TrackingLive $live, private readonly ProjectHistory $history, private readonly Scans $scans, private readonly ActivityLogger $activity) {}

    /** @param  array<string, mixed>|null  $expected  Filter; see ContainerFilter */
    public function create(User $actor, Project $project, string $kind, string $name, ?array $expected, string $key): CheckList
    {
        $key = "{$actor->id}:{$key}";

        return ProjectTransaction::run($actor, $project, 'create', function (Project $project) use ($actor, $kind, $name, $expected, $key) {
            $before = CheckList::query()->where('request_key', $key)->first();
            if ($before !== null) {
                return $before; // sent twice
            }
            $ids = $kind === self::BATCH ? [] : ContainerFilter::query($actor, $project, $expected ?? [])->orderBy('sample_id')->orderBy('number')->limit(ContainerFilter::MAX + 1)->pluck('sample_containers.id')->all();
            $kind === self::BATCH || $ids !== [] || throw ValidationException::withMessages(['expected' => ['No container fits this choice.']]);
            count($ids) <= ContainerFilter::MAX || throw ValidationException::withMessages(['expected' => ['A list can have '.ContainerFilter::MAX.' containers at most. Choose fewer.']]);
            $list = CheckList::query()->create(['project_id' => $project->id, 'kind' => $kind, 'name' => $name, 'request_key' => $key, 'created_by' => $actor->id]);
            self::expect($list, $ids);
            $kind === self::BATCH || $this->history->add($project, 'check_list_created', "Started the check list {$name}", null, ['containers' => count($ids)]);
            $this->live->note($project->id, 'list', $list->id, $list->version);

            return $list;
        }, (new CheckList)->fill(['project_id' => $project->id]));
    }

    /** A stock check: everything that should be in a storage place now. Also what the person may not open, so that the count is right. */
    public function ofPlace(User $actor, StoragePlace $place, string $name, string $key): CheckList
    {
        StorageService::works(CustodyAccess::for($actor), $place) || CustodyAccess::refuse();
        $key = "{$actor->id}:{$key}";

        return DB::transaction(function () use ($actor, $place, $name, $key) {
            StoragePlace::query()->whereKey($place->id)->lockForUpdate()->value('id');
            if (($before = CheckList::query()->where('request_key', $key)->first()) !== null) {
                return $before; // sent twice
            }
            $ids = SampleContainer::query()->whereIn('storage_place_id', StorageService::within($place))->orderBy('sample_id')->orderBy('number')->limit(ContainerFilter::MAX + 1)->pluck('id')->all();
            count($ids) <= ContainerFilter::MAX || throw ValidationException::withMessages(['storage_place_id' => ['A list can have '.ContainerFilter::MAX.' containers at most. Choose a smaller place.']]);
            $list = CheckList::query()->create(['storage_place_id' => $place->id, 'kind' => self::CHECK, 'name' => $name, 'request_key' => $key, 'created_by' => $actor->id]);
            self::expect($list, $ids);
            $this->activity->log('samples', 'stock_check_started', "Started a stock check of {$place->path}", $place, null, ['containers' => count($ids)]);
            $this->live->note(null, 'list', $list->id, $list->version);

            return $list;
        });
    }

    /** @param  list<int>  $ids */
    private static function expect(CheckList $list, array $ids): void
    {
        foreach (array_chunk($ids, 500) as $some) {
            CheckListItem::query()->toBase()->insert(array_map(fn (int $id) => ['organization_id' => $list->organization_id, 'check_list_id' => $list->id, 'sample_container_id' => $id, 'is_expected' => true], $some));
        }
    }

    /**
     * One scan. A container that is there already is counted once, whoever scanned it.
     *
     * @return array{result: string, container: ?SampleContainer, message: string}
     */
    public function scan(User $actor, CheckList $list, string $text): array
    {
        $code = $this->scans->find($actor, $text);
        $container = $code->container;
        $refused = fn (string $result, string $message) => ['result' => $result, 'container' => null, 'message' => $message];
        if ($container === null) {
            return $refused('unused', 'This pre-printed label is not linked to a container yet.');
        }
        if ($list->project_id !== null && $code->project_id !== $list->project_id) {
            return $refused('other_project', 'This container belongs to another project. It was not added.');
        }
        if ($container->trashed()) {
            return $refused('removed', 'This container was removed from its sample. It was not added.');
        }
        $old = $code->status === 'replaced' ? ' Its label was replaced: use the new one.' : '';

        return $this->change($actor, $list, function (CheckList $list) use ($actor, $container, $old) {
            $item = $list->items()->where('sample_container_id', $container->id)->first();
            if ($item?->found_at !== null) {
                return ['result' => 'repeat', 'container' => $container, 'message' => 'Scanned already.'.$old];
            }
            if ($item === null) {
                $list->items()->count() < ($list->kind === self::BATCH ? self::MAX_BATCH : 2 * ContainerFilter::MAX) || throw ApiException::conflict('This list is full.');
                $item = new CheckListItem(['check_list_id' => $list->id, 'sample_container_id' => $container->id, 'is_expected' => false]);
            }
            $item->fill(['found_by' => $actor->id, 'found_at' => now()])->save();
            $this->changed($list);

            return match (true) {
                $list->kind === self::BATCH => ['result' => 'added', 'container' => $container, 'message' => 'Added.'.$old],
                $item->is_expected => ['result' => 'found', 'container' => $container, 'message' => 'Found.'.$old],
                default => ['result' => 'unexpected', 'container' => $container, 'message' => 'Not expected on this list.'.$old],
            };
        });
    }

    /** Takes back a scan. An expected container is missing again. */
    public function remove(User $actor, CheckList $list, int $container): void
    {
        $this->change($actor, $list, function (CheckList $list) use ($container) {
            $item = $list->items()->where('sample_container_id', $container)->whereNotNull('found_at')->firstOrFail();
            $item->is_expected ? $item->fill(['found_by' => null, 'found_at' => null])->save() : $item->delete();
            $this->changed($list);
        });
    }

    public function close(User $actor, CheckList $list): void
    {
        $this->change($actor, $list, function (CheckList $list, ?Project $project) {
            $list->fill(['status' => 'closed', 'closed_at' => now()])->save();
            $counts = self::counts($list);
            match (true) {
                $project === null => $this->activity->log('samples', 'stock_check_closed', "Closed the stock check of {$list->place->path}", $list->place, null, $counts),
                $list->kind === self::BATCH => null, default => $this->history->add($project, 'check_list_closed', "Closed the check list {$list->name}", null, $counts),
            };
            $this->live->note($list->project_id, 'list', $list->id, $list->version);
        });
    }

    /** @return array{expected: int, found: int, missing: int, unexpected: int} */
    public static function counts(CheckList $list): array
    {
        $n = CheckListItem::query()->toBase()->where('check_list_id', $list->id)
            ->selectRaw('COALESCE(SUM(CASE WHEN is_expected = 1 THEN 1 ELSE 0 END), 0) AS expected, COALESCE(SUM(CASE WHEN is_expected = 1 AND found_at IS NOT NULL THEN 1 ELSE 0 END), 0) AS found, COALESCE(SUM(CASE WHEN is_expected = 0 THEN 1 ELSE 0 END), 0) AS unexpected')->first();

        return ['expected' => (int) $n->expected, 'found' => (int) $n->found, 'missing' => (int) $n->expected - (int) $n->found, 'unexpected' => (int) $n->unexpected];
    }

    private function change(User $actor, CheckList $list, \Closure $change): mixed
    {
        $work = function (?Project $project, CheckList $list) use ($change) {
            $list->status === 'open' || throw new ApiException('This list is closed.', 409, errorCode: 'list_closed');

            return $change($list, $project);
        };
        if ($list->project_id !== null) {
            return ProjectTransaction::run($actor, Project::query()->findOrFail($list->project_id), 'update', $work, $list);
        }
        StorageService::works(CustodyAccess::for($actor), $list->place) || CustodyAccess::refuse();

        return DB::transaction(fn () => $work(null, CheckList::query()->lockForUpdate()->with('place')->findOrFail($list->id)));
    }

    private function changed(CheckList $list): void
    {
        $list->version++; // HasVersion sets the next number
        $list->save();
        $this->live->note($list->project_id, 'list', $list->id, $list->version);
    }
}

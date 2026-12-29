<?php

namespace App\Services\Tracking;

use App\Exceptions\ApiException;
use App\Models\CheckList;
use App\Models\CheckListItem;
use App\Models\Project;
use App\Models\SampleContainer;
use App\Models\User;
use App\Services\Projects\ProjectHistory;
use App\Services\Projects\ProjectTransaction;
use App\Support\Tracking\ContainerFilter;
use Illuminate\Validation\ValidationException;

/** Lists that several people scan into at the same time. The row of the project is locked for each scan, and the database has each container once. */
class CheckLists
{
    public const CHECK = 'check';

    public const BATCH = 'batch';

    /** Containers of a batch list: as many as one action can take. */
    public const MAX_BATCH = 200;

    public function __construct(private readonly TrackingLive $live, private readonly ProjectHistory $history, private readonly Scans $scans) {}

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
            foreach (array_chunk($ids, 500) as $some) {
                CheckListItem::query()->toBase()->insert(array_map(fn (int $id) => ['organization_id' => $list->organization_id, 'check_list_id' => $list->id, 'sample_container_id' => $id, 'is_expected' => true], $some));
            }
            $kind === self::BATCH || $this->history->add($project, 'check_list_created', "Started the check list {$name}", null, ['containers' => count($ids)]);
            $this->live->note($project->id, 'list', $list->id, $list->version);

            return $list;
        }, (new CheckList)->fill(['project_id' => $project->id]));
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
        if ($code->project_id !== $list->project_id) {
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
        $this->change($actor, $list, function (CheckList $list, Project $project) {
            $list->fill(['status' => 'closed', 'closed_at' => now()])->save();
            $counts = self::counts($list);
            $list->kind === self::BATCH || $this->history->add($project, 'check_list_closed', "Closed the check list {$list->name}", null, $counts);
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
        return ProjectTransaction::run($actor, Project::query()->findOrFail($list->project_id), 'update', function (Project $project, CheckList $list) use ($change) {
            $list->status === 'open' || throw new ApiException('This list is closed.', 409, errorCode: 'list_closed');

            return $change($list, $project);
        }, $list);
    }

    private function changed(CheckList $list): void
    {
        $list->version++; // HasVersion sets the next number
        $list->save();
        $this->live->note($list->project_id, 'list', $list->id, $list->version);
    }
}

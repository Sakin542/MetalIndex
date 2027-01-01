<?php

namespace App\Services\Tracking;

use App\Enums\CustodyCondition;
use App\Enums\CustodyEventType;
use App\Models\CustodyEvent;
use App\Models\Laboratory;
use App\Models\Project;
use App\Models\Sample;
use App\Models\SampleContainer;
use App\Models\User;
use App\Services\Custody\CustodyAccess;
use App\Support\Projects\ProjectAccess;
use App\Support\Samples\SampleLists;
use App\Support\Tracking\ContainerFilter;
use App\Support\Tracking\LabelLayout;
use App\Support\Tracking\TrackedContainer;
use Illuminate\Database\Eloquent\Builder;

/** Where the containers of a project are, from the last thing that was written down about each. */
class TrackingBoard
{
    private const ROWS = 10;

    private const PLACES = 50;

    public function __construct(private readonly TrackedContainer $present) {}

    /** @param  array<string, mixed>  $filter  @return array<string, mixed> */
    public function of(User $user, Project $project, array $filter): array
    {
        $internal = CustodyAccess::for($user)->seesInternal($project->id);
        $all = function () use ($user, $project, $filter) {
            $rows = ContainerFilter::query($user, $project, $filter);
            // Without a status: only what somebody still waits for.
            isset($filter['status']) || isset($filter['laboratory']) || ContainerFilter::current($rows);

            return $rows;
        };
        $only = function (string $what) use ($all) {
            $rows = $all();
            ContainerFilter::{$what}($rows);

            return $rows;
        };
        $list = fn (Builder $rows) => TrackedContainer::load($rows)->limit(self::ROWS)->get()->map($this->present->row(...))->all();
        $byHolder = $all()->toBase()->selectRaw('holder_id, CASE WHEN last_event_id IS NULL THEN 0 ELSE 1 END AS tracked, COUNT(*) AS n')->groupByRaw('holder_id, CASE WHEN last_event_id IS NULL THEN 0 ELSE 1 END')->get();
        $names = User::query()->whereKey($byHolder->pluck('holder_id')->filter())->pluck('name', 'id');

        return [
            'counts' => [
                'containers' => (int) $byHolder->sum('n'), 'held' => (int) $byHolder->whereNotNull('holder_id')->sum('n'), 'untracked' => (int) $byHolder->where('tracked', 0)->sum('n'),
                'gaps' => $only('gaps')->count(), 'holding' => $only('holdingSoon')->count(), 'problems' => $only('problems')->count(),
            ],
            'by_holder' => $byHolder->map(fn (object $r) => ['id' => $r->holder_id, 'name' => $r->holder_id === null ? null : $names[$r->holder_id], 'tracked' => (bool) $r->tracked, 'count' => (int) $r->n])->sortByDesc('count')->values()->all(),
            'by_location' => $all()->toBase()->whereNotNull('last_location')->selectRaw('last_location AS name, COUNT(*) AS n')->groupBy('last_location')->orderByDesc('n')->limit(self::PLACES)->get()->map(fn (object $r) => ['name' => $r->name, 'count' => (int) $r->n])->all(),
            'gaps' => $list($only('gaps')->orderBy('last_event_at')->orderBy('sample_containers.id')),
            'holding' => $list($only('holdingSoon')->orderBy(Sample::query()->select('holding_ends_at')->whereColumn('samples.id', 'sample_containers.sample_id')->limit(1))->orderBy('sample_containers.id')),
            'problems' => $list($only('problems')->orderByDesc('last_event_at')->orderBy('sample_containers.id')),
            'events' => CustodyEvent::query()->where('custody_events.project_id', $project->id)->whereIn('sample_container_id', $all()->select('sample_containers.id'))->with([...self::EVENT, 'sample:id,organization_id,project_id,sample_code'])
                ->latest('id')->limit(15)->get()->map(fn (CustodyEvent $e) => self::event($e, $internal))->all(),
            'gap_hours' => ContainerFilter::gapHours(),
        ];
    }

    /** What event() needs. */
    public const EVENT = [
        'user:id,name', 'container:id,organization_id,number', 'previousHolder:id,name', 'fromPlace:id,organization_id,path', 'toUser:id,name', 'place:id,organization_id,path',
        'laboratory:id,organization_id,name', 'transfer:id,organization_id,number,type',
    ];

    /** @param  bool  $internal  Notes are only for people who work with the samples  @return array<string, mixed> */
    public static function event(CustodyEvent $e, bool $internal): array
    {
        $who = fn (string $person, string $place, ?string $outside) => $e->{$person} === null && $e->{$place} === null && $outside === null ? null
            : ['person' => $e->{$person}?->only(['id', 'name']), 'place' => $e->{$place}?->only(['id', 'path']), 'outside' => $outside];

        return [
            'id' => $e->id, 'type' => $e->type->value, 'title' => $e->type->label(), 'at' => $e->occurred_at->toIso8601String(), 'person' => $e->user->name, 'user_id' => $e->user_id, 'location' => $e->location,
            'condition' => $e->condition?->value, 'temperature' => $e->temperature === null ? null : (float) $e->temperature, 'note' => $internal ? $e->note : null, 'corrects_id' => $e->corrects_id, 'did_not_happen' => $e->did_not_happen,
            ...($e->latitude === null || ! ProjectAccess::ofRequest(request())->seesProject($e->project_id) ? ['latitude' => null, 'longitude' => null, 'gps_accuracy' => null] : ['latitude' => (float) $e->latitude, 'longitude' => (float) $e->longitude, 'gps_accuracy' => $e->gps_accuracy === null ? null : (float) $e->gps_accuracy]),
            'device_at' => $e->device_at?->toIso8601String(), 'has_photo' => $e->photo_path !== null, 'container' => ['id' => $e->sample_container_id, 'number' => $e->container->number],
            // When the server got it; "at" is when it happened.
            'recorded_at' => $e->created_at->toIso8601String(), 'is_late' => $e->is_late, 'source' => $e->source, 'seal_number' => $e->seal_number,
            'from' => $who('previousHolder', 'fromPlace', $e->from_outside), 'to' => $who('toUser', 'place', $e->outside_holder), 'laboratory' => $e->laboratory?->only(['id', 'name']),
            'transfer' => $e->transfer?->only(['id', 'number', 'type']), 'sequence' => $e->sequence, 'fingerprint' => $e->fingerprint,
            'sample' => $e->relationLoaded('sample') ? $e->sample?->only(['id', 'sample_code']) : null,
        ];
    }

    /** Choices of the forms and filters. @return array<string, mixed> */
    public function options(User $user, Project $project): array
    {
        $containers = fn () => ContainerFilter::query($user, $project, []);
        $texts = fn (string $column) => $containers()->toBase()->whereNotNull($column)->distinct()->orderBy($column)->limit(200)->pluck($column);

        return [
            'locations' => $texts('last_location')->concat($texts('storage_place'))->concat(Laboratory::query()->orderBy('name')->limit(100)->pluck('name'))->map(fn ($t) => trim((string) $t))->filter()->unique(fn (string $t) => mb_strtolower($t))->sort(SORT_NATURAL | SORT_FLAG_CASE)->values()->all(),
            'holders' => User::query()->whereKey($containers()->whereNotNull('holder_id')->distinct()->pluck('holder_id'))->orderBy('name')->get(['id', 'name'])->map->only(['id', 'name'])->all(),
            'sites' => $project->samplingSites()->orderBy('site_code')->get(['id', 'organization_id', 'site_code', 'site_name'])->map->only(['id', 'site_code', 'site_name'])->all(),
            'types' => array_map(fn (CustodyEventType $t) => ['value' => $t->value, 'label' => $t->label(), 'needs_location' => $t->needsLocation()], CustodyEventType::BY_HAND),
            'conditions' => array_map(fn (CustodyCondition $c) => ['value' => $c->value, 'label' => $c->label(), 'problem' => $c->isProblem()], CustodyCondition::cases()),
            'sizes' => array_map(fn (string $key, array $s) => ['value' => $key, 'label' => $s[0], 'width' => $s[1], 'height' => $s[2]], array_keys(LabelLayout::SIZES), LabelLayout::SIZES), 'limits' => LabelLayout::LIMITS,
            'container_types' => SampleLists::CONTAINERS, 'gap_hours' => ContainerFilter::gapHours(),
        ];
    }
}

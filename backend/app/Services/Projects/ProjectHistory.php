<?php

namespace App\Services\Projects;

use App\Models\HeavyMetal;
use App\Models\Project;
use App\Models\ProjectStudyArea;
use App\Models\Sample;
use App\Models\SampleTransfer;
use App\Models\SamplingPlan;
use App\Models\SamplingSite;
use App\Models\SamplingVisit;
use App\Models\User;
use App\Services\Access\ActivityLogger;
use BackedEnum;
use Illuminate\Database\Eloquent\Model;

/** The change history of a project, a sampling site, a sampling plan or a sample: who, what, when, old value and new value. */
class ProjectHistory
{
    private const HIDDEN = ['id', 'organization_id', 'project_id', 'version', 'created_at', 'updated_at', 'position', 'project_manager_id', 'import_key', 'status_before_archive', 'field_uuid', 'proposed_in_visit_id', 'sampling_site_id', 'created_by', 'root_plan_id', 'version_number'];

    /** Of a sample. What is worked out from other fields is left out, and so is the status: it has a history of its own. */
    private const HIDDEN_OF_SAMPLE = [
        'id', 'organization_id', 'project_id', 'version', 'created_at', 'updated_at', 'created_by', 'status', 'sample_code', 'collected_at', 'entered_at', 'depth_top_m', 'depth_bottom_m',
        'site_distance_m', 'holding_ends_at', 'request_key', 'import_key', 'prepared_key', 'sampling_plan_point_id', 'received_at_lab_at', 'field_uuid', 'field_reasons',
    ];

    /** Column of a sample => what people call it */
    private const SAMPLE_NAMES = [
        'collected_by' => 'collector', 'sampling_site_id' => 'site', 'sampling_visit_id' => 'visit', 'original_sample_id' => 'duplicate_of', 'team_member_ids' => 'team', 'sample_description' => 'notes',
        'sample_depth' => 'depth_top', 'type_details' => 'details', 'field_code' => 'field_id', 'collected_timezone' => 'time_zone',
    ];

    public function __construct(private readonly ActivityLogger $activity) {}

    /** @param  array<string, mixed>|null  $old  @param  array<string, mixed>|null  $new */
    public function add(Project|SamplingSite|SamplingPlan|Sample|SampleTransfer $subject, string $action, string $description, ?array $old = null, ?array $new = null, ?string $reason = null, ?User $actor = null): void
    {
        $module = match ($subject::class) {
            Project::class => 'projects', SamplingSite::class => 'sites', SamplingPlan::class => 'sampling', Sample::class, SampleTransfer::class => 'samples',
        };
        $this->activity->log($module, $action, $description, $subject, $old ?: null, $new ?: null, $reason, $actor);
    }

    /** Saves the record and notes what changed. Without a change nothing is written. */
    public function save(Project $project, Model $record, string $action, string $description, ?string $reason = null): void
    {
        [$before, $after] = $this->changes($record);
        $changed = $record->isDirty() || ! $record->exists;
        $record->save();

        if ($changed) {
            $this->add($project, $action, $description, $before, $after, $reason);
        }
    }

    /** What saving the record will change, in words. @return array{array<string, mixed>, array<string, mixed>} */
    public function changes(Model $record): array
    {
        $dirty = array_diff(array_keys($record->getDirty()), $record instanceof Sample ? self::HIDDEN_OF_SAMPLE : self::HIDDEN);
        $before = $record->exists ? $this->readable($record, $record->getOriginal(), $dirty) : [];
        $after = $this->readable($record, array_combine($dirty, array_map($record->getAttribute(...), $dirty)), $dirty);

        return [$before, array_filter($after, fn ($value, $key) => $value !== null || isset($before[$key]), ARRAY_FILTER_USE_BOTH)];
    }

    /** What a removed record contained. */
    public function remove(Project $project, Model $record, string $action, string $description): void
    {
        $keys = array_diff(array_keys($record->getAttributes()), self::HIDDEN);
        $this->add($project, $action, $description, array_filter($this->readable($record, $record->getOriginal(), $keys), fn ($value) => $value !== null));
        $record->delete();
    }

    /** Names instead of IDs, and the size of a boundary instead of its points. */
    private function readable(Model $record, array $values, array $keys): array
    {
        $readable = [];
        foreach ($keys as $key) {
            $value = $values[$key] ?? null;
            $name = $key === 'owner_id' ? 'owner' : ($record instanceof Sample ? self::SAMPLE_NAMES[$key] ?? $key : $key);
            $readable[$name] = match (true) {
                $value === null, $value === [] => null,
                // Personal notes are not for everybody who sees the history.
                $key === 'sample_description' => '(not shown)',
                $key === 'sampling_site_id' => SamplingSite::query()->withTrashed()->whereKey($value)->value('site_code'),
                $key === 'original_sample_id' => Sample::query()->withTrashed()->whereKey($value)->value('sample_code'),
                $key === 'sampling_visit_id' => SamplingVisit::query()->find($value)?->start_date->toDateString(),
                $key === 'team_member_ids' => User::query()->whereKey($value)->orderBy('name')->pluck('name')->implode(', '),
                is_bool($value) => $value ? 'yes' : 'no',
                in_array($key, ['owner_id', 'collected_by'], true) => User::query()->whereKey($value)->value('name'),
                $key === 'target_metals' => HeavyMetal::query()->whereIn('id', $value)->orderBy('symbol')->pluck('symbol')->implode(', '),
                $key === 'boundary' && $record instanceof ProjectStudyArea => $this->points($value).' points',
                in_array($key, ['area', 'line'], true) && $record instanceof SamplingPlan => $this->countPoints($value['coordinates']).' points',
                $key === 'seasons' => implode(', ', array_map(fn (array $s) => "{$s['name']} {$s['from']} to {$s['to']}", $value)),
                $key === 'field_requirements' => implode(', ', [...array_map(fn ($n, $kind) => str_replace('_', ' ', $kind).": {$n}", $value['qc'] ?? [], array_keys($value['qc'] ?? [])), ...array_map(fn (string $c) => 'photo: '.str_replace('_', ' ', $c), $value['photos'] ?? [])]),
                $key === 'settings' => implode(', ', array_map(fn ($v, $k) => str_replace('_', ' ', $k).': '.(is_array($v) ? implode(' ', $v) : $v), $value, array_keys($value))),
                $value instanceof BackedEnum => $value->value,
                $key === 'coordinates_captured_at' => $value->format('Y-m-d H:i'),
                $value instanceof \DateTimeInterface => $value->format('Y-m-d'),
                in_array($key, ['details', 'type_details'], true) => implode(', ', array_map(fn ($v, $k) => str_replace('_', ' ', $k).': '.(is_bool($v) ? ($v ? 'yes' : 'no') : $v), $value, array_keys($value))),
                is_array($value) => implode(', ', $value),
                default => $value,
            };
        }

        return $readable;
    }

    private function points(array $boundary): int
    {
        $rings = $boundary['type'] === 'Polygon' ? $boundary['coordinates'] : array_merge(...$boundary['coordinates']);

        return array_sum(array_map(count(...), $rings));
    }

    /** In coordinates of any depth. */
    private function countPoints(array $coordinates): int
    {
        return is_array($coordinates[0]) ? array_sum(array_map($this->countPoints(...), $coordinates)) : 1;
    }
}

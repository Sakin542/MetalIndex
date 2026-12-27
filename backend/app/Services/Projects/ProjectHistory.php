<?php

namespace App\Services\Projects;

use App\Models\HeavyMetal;
use App\Models\Project;
use App\Models\ProjectStudyArea;
use App\Models\User;
use App\Services\Access\ActivityLogger;
use BackedEnum;
use Illuminate\Database\Eloquent\Model;

/** The change history of a project: who, what, when, old value and new value. */
class ProjectHistory
{
    private const HIDDEN = ['id', 'organization_id', 'project_id', 'version', 'created_at', 'updated_at', 'position', 'project_manager_id', 'import_key', 'status_before_archive'];

    public function __construct(private readonly ActivityLogger $activity) {}

    /** @param  array<string, mixed>|null  $old  @param  array<string, mixed>|null  $new */
    public function add(Project $project, string $action, string $description, ?array $old = null, ?array $new = null, ?string $reason = null): void
    {
        $this->activity->log('projects', $action, $description, $project, $old ?: null, $new ?: null, $reason);
    }

    /** Saves the record and notes what changed. Without a change nothing is written. */
    public function save(Project $project, Model $record, string $action, string $description, ?string $reason = null): void
    {
        $dirty = array_diff(array_keys($record->getDirty()), self::HIDDEN);
        $before = $record->exists ? $this->readable($record, $record->getOriginal(), $dirty) : [];
        $after = $this->readable($record, array_combine($dirty, array_map($record->getAttribute(...), $dirty)), $dirty);
        $changed = $record->isDirty() || ! $record->exists;
        $record->save();

        if ($changed) {
            $this->add($project, $action, $description, $before, array_filter($after, fn ($value, $key) => $value !== null || isset($before[$key]), ARRAY_FILTER_USE_BOTH), $reason);
        }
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
            $name = $key === 'owner_id' ? 'owner' : $key;
            $readable[$name] = match (true) {
                $value === null, $value === [] => null,
                $key === 'owner_id' => User::query()->whereKey($value)->value('name'),
                $key === 'target_metals' => HeavyMetal::query()->whereIn('id', $value)->orderBy('symbol')->pluck('symbol')->implode(', '),
                $key === 'boundary' && $record instanceof ProjectStudyArea => $this->points($value).' points',
                $value instanceof BackedEnum => $value->value,
                $value instanceof \DateTimeInterface => $value->format('Y-m-d'),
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
}

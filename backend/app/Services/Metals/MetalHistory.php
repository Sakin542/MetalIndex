<?php

namespace App\Services\Metals;

use App\Enums\MetalField;
use App\Http\Resources\MetalResource;
use App\Models\HeavyMetal;
use App\Models\MetalVersion;

/** Every version of a metal, the newest first: what changed, from which source, who did it, when and why. */
class MetalHistory
{
    private const LABELS = ['symbol' => 'Symbol', 'name' => 'Name', 'name_bn' => 'Bangla name', 'atomic_number' => 'Atomic number', 'type' => 'Type', 'parent_id' => 'Form of', 'chemical_group' => 'Chemical group', 'state' => 'State', 'default_units' => 'Default units'];

    /** @return list<array<string, mixed>> */
    public function of(HeavyMetal $metal): array
    {
        $versions = $metal->versions()->with('creator:id,name')->limit(500)->get();
        $parents = HeavyMetal::query()->whereKey($versions->flatMap(fn (MetalVersion $v) => array_values($v->changes['parent_id'] ?? []))->filter()->unique())->pluck('name', 'id');

        return $versions->map(fn (MetalVersion $v) => [
            'version' => $v->version, 'action' => $v->action, 'reason' => $v->reason, 'at' => $v->created_at?->toIso8601String(),
            'person' => MetalResource::person($metal, $v->created_by, $v->creator->name ?? 'MetalIndex'),
            'changes' => collect($v->changes)->map(fn (array $change, string $key) => [
                'field' => $key, 'label' => self::label($key),
                'old' => $key === 'parent_id' ? $parents[$change['old']] ?? null : $change['old'], 'new' => $key === 'parent_id' ? $parents[$change['new']] ?? null : $change['new'],
            ])->values()->all(),
        ])->all();
    }

    private static function label(string $key): string
    {
        [$field, $subject] = [...explode(': ', $key, 2), null];

        return (self::LABELS[$field] ?? MetalField::tryFrom($field)?->label() ?? $field).($subject === null ? '' : " ({$subject})");
    }
}

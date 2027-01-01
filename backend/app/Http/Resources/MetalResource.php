<?php

namespace App\Http\Resources;

use App\Enums\MetalField;
use App\Models\HeavyMetal;
use App\Models\MetalValue;
use App\Support\Tenancy\TenantContext;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;
use Illuminate\Support\Facades\Gate;

/**
 * JSON shape of a metal, public for the standard ones. Every scientific value is in
 * "values" with its source; what nobody confirmed is named in "missing" and has no value.
 *
 * @mixin HeavyMetal
 */
class MetalResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'symbol' => $this->symbol,
            'name' => $this->name,
            'name_bn' => $this->name_bn,
            'atomic_number' => $this->atomic_number,
            'cas_number' => $this->cas_number,
            'atomic_mass' => $this->atomic_mass,
            'type' => $this->type->value,
            'type_label' => $this->type->description(),
            'chemical_group' => $this->chemical_group,
            'description' => $this->description,
            'is_active' => $this->is_active,
            'state' => $this->state->value,
            'is_standard' => $this->isStandard(),
            'is_form' => $this->isForm(),
            'parent' => $this->whenLoaded('parent', fn () => $this->parent?->only(['id', 'symbol', 'name'])),
            'forms' => $this->whenLoaded('forms', fn () => $this->forms->map->only(['id', 'symbol', 'name'])->all()),
            'default_units' => $this->default_units ?? [],
            'values' => $this->whenLoaded('values', fn () => $this->values->map($this->value(...))->all()),
            'missing' => $this->whenLoaded('values', fn () => $this->missing()),
            'verified' => $this->isStandard() ? null : ($this->verified_at === null ? false : ['by' => $this->whenLoaded('verifier', fn () => $this->verifier?->name), 'at' => $this->verified_at->toIso8601String()]),
            'version' => $this->version,
            'standard_limits_count' => $this->whenCounted('standardLimits'),
            'standard_limits' => StandardLimitResource::collection($this->whenLoaded('standardLimits')),
            'created_at' => $this->created_at?->toIso8601String(),
            'updated_at' => $this->updated_at?->toIso8601String(),
        ];
    }

    /** What this person may do with it. @return array<string, bool> */
    public static function can(HeavyMetal $metal): array
    {
        $can = [];
        foreach (['update', 'accept', 'verify', 'archive', 'restore', 'delete'] as $ability) {
            $can[$ability] = match ($ability) {
                'update' => $metal->state->value !== 'archived', 'accept' => $metal->state->value === 'draft', 'verify' => $metal->state->value === 'active' && $metal->verified_at === null,
                'archive' => $metal->state->value !== 'archived', 'restore' => $metal->state->value === 'archived', 'delete' => ! $metal->isStandard(),
            } && Gate::allows($ability, $metal);
        }

        return $can;
    }

    /** @return array<string, mixed> */
    private function value(MetalValue $value): array
    {
        $words = match ($value->field) {
            MetalField::Role => MetalField::ROLES[$value->value] ?? $value->value,
            MetalField::IarcGroup => "Group {$value->value}: ".(MetalField::IARC_GROUPS[$value->value] ?? ''),
            default => $value->value,
        };

        return [...$value->parts(), 'label' => $value->field->label(), 'text' => $words, 'checked_by' => self::person($this->resource, $value->checked_by, $value->checked_by_name)];
    }

    /** Names of platform administrators are not for everybody. */
    public static function person(HeavyMetal $metal, ?int $id, ?string $name): ?string
    {
        return $metal->isStandard() && $id !== null && (TenantContext::current()->id() !== null || ! request()->user('sanctum')?->hasPermission('metals.manage')) ? 'MetalIndex administrator' : $name;
    }
}

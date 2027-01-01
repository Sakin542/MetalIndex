<?php

namespace App\Http\Resources\Laboratory;

use App\Models\Laboratory;
use App\Services\Laboratory\LaboratoryAccess;
use App\Support\Projects\ProjectAccess;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/** The profile of a laboratory, for everybody who may see it. @mixin Laboratory */
class LaboratoryResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        $access = LaboratoryAccess::of(ProjectAccess::ofRequest($request));

        return [
            ...$this->only(['id', 'name', 'name_bn', 'laboratory_code', 'registration_number', 'address', 'city', 'country', 'phone', 'email', 'website', 'timezone', 'opening_hours', 'delivery_instructions', 'accreditation_number', 'accreditation_body', 'version']),
            'zone' => $this->zone(), 'type' => $this->type?->value, 'status' => $this->status->value, 'state_reason' => $this->state_reason, 'next' => array_map(fn ($s) => $s->value, $this->status->next()),
            'latitude' => $this->latitude === null ? null : (float) $this->latitude, 'longitude' => $this->longitude === null ? null : (float) $this->longitude,
            'sample_types' => $this->sample_types ?? [], 'contacts' => (object) ($this->contacts ?? []), 'has_logo' => $this->logo_path !== null, 'updated_at' => $this->updated_at?->toIso8601String(),
            'people_count' => $this->whenCounted('open_members'), 'instruments_count' => $this->whenCounted('instruments'), 'methods_count' => $this->whenCounted('methods'),
            'role' => $access->role($this->id)?->value,
            'can' => [
                'run' => $access->runs(), 'manage' => $access->manages($this->id), 'review' => $access->reviews($this->id), 'work' => $access->works($this->id), 'inside' => $access->inside($this->id),
                // The boxes and buttons of the chain of custody; they ask for a platform role as well.
                'receive' => $access->access->may('samples.review') && in_array($this->id, $access->access->workLaboratoryIds(), true),
            ],
        ];
    }
}

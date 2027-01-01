<?php

namespace App\Http\Resources\Laboratory;

use App\Models\LaboratoryAuthorization;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/** Load it with the relations of RELATIONS. @mixin LaboratoryAuthorization */
class AuthorizationResource extends JsonResource
{
    public const RELATIONS = ['laboratory', 'member.user:id,name', 'method', 'instrument', 'approver:id,name', 'ender:id,name'];

    public function toArray(Request $request): array
    {
        $today = $this->laboratory->today();

        return [
            'id' => $this->id, 'member' => ['id' => $this->laboratory_member_id, 'name' => $this->member->personName()], 'method' => $this->method->only(['id', 'code', 'name']), 'instrument' => $this->instrument?->only(['id', 'name', 'instrument_code']),
            'sample_types' => $this->sample_types, 'work' => $this->work, 'valid_from' => $this->valid_from->toDateString(), 'valid_until' => $this->valid_until?->toDateString(), 'evidence' => $this->evidence,
            'approved_by' => $this->approver?->name, 'approved_at' => $this->created_at->toIso8601String(), 'ended_at' => $this->ended_at?->toIso8601String(), 'ended_by' => $this->ender?->name, 'end_reason' => $this->end_reason,
            'state' => match (true) {
                $this->ended_at !== null || ($this->valid_until !== null && $this->valid_until->toDateString() < $today) => 'ended', $this->valid_from->toDateString() > $today => 'later', default => 'valid',
            }, 'days_left' => $this->valid_until === null ? null : (int) \Illuminate\Support\Carbon::parse($today)->diffInDays(\Illuminate\Support\Carbon::parse($this->valid_until->toDateString()), false),
        ];
    }
}

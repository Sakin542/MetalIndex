<?php

namespace App\Http\Resources\Laboratory;

use App\Models\Instrument;
use App\Models\LaboratoryMethod;
use App\Models\LaboratoryMethodVersion;
use App\Services\Laboratory\Capabilities;
use App\Services\Laboratory\LaboratoryAccess;
use App\Support\Projects\ProjectAccess;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/** Drafts, and how the laboratory works, are only for its own people. @mixin LaboratoryMethod */
class LaboratoryMethodResource extends JsonResource
{
    /** @param  \Illuminate\Contracts\Database\Eloquent\Builder  $query */
    public static function load($query)
    {
        return $query->with(['published' => fn ($q) => $q->with(AnalyticalMethodResource::RELATIONS), 'creator:id,name', 'versions' => fn ($q) => $q->orderByDesc('number')->with(['creator:id,name', 'submitter:id,name', 'approver:id,name', 'instruments', 'performances' => fn ($p) => $p->orderBy('heavy_metal_id')->orderBy('id')->with(['instrument', 'enterer:id,name'])])]);
    }

    public function toArray(Request $request): array
    {
        $access = LaboratoryAccess::of(ProjectAccess::ofRequest($request));
        $inside = $access->inside($this->laboratory_id);

        return [
            ...$this->only(['id', 'laboratory_id', 'code', 'name', 'kind']), 'published' => $this->published === null ? null : (new AnalyticalMethodResource($this->published))->resolve($request), 'created_by' => $this->creator?->name, 'created_at' => $this->created_at->toIso8601String(),
            'versions' => $this->versions->filter(fn (LaboratoryMethodVersion $v) => $inside || in_array($v->state->value, ['approved', 'replaced'], true))->map(fn (LaboratoryMethodVersion $v) => $this->version($v, $access, $inside, $request->user()->getKey()))->values()->all(),
            'can' => ['work' => $access->works($this->laboratory_id), 'review' => $access->reviews($this->laboratory_id), 'inside' => $inside],
        ];
    }

    /** @return array<string, mixed> */
    private function version(LaboratoryMethodVersion $v, LaboratoryAccess $access, bool $inside, int $me): array
    {
        $listed = $this->published?->analytes->pluck('heavy_metal_id')->all();
        $types = $this->published?->applicable_sample_types;
        $own = in_array($me, [$v->created_by, $v->submitted_by], true);

        return [
            ...$v->only(['id', 'number', 'technique', 'metal_ids', 'sample_types', 'version']), 'fractions' => $v->fractions ?? [], 'state' => $v->state->value, 'state_label' => $v->state->label(), ...($inside ? $v->only(['sop_number', 'changes', 'reason', 'returned_reason']) : []),
            // What the published document does not name. It is shown, not refused: a laboratory can have validated it.
            'outside_metals' => $listed === null ? [] : array_values(array_diff($v->metal_ids, $listed)), 'outside_types' => $types === null ? [] : array_values(array_diff($v->sample_types, $types)),
            'instruments' => $v->instruments->map(fn (Instrument $i) => [...$i->only(['id', 'name', 'instrument_code']), 'state' => $i->operational_status->value])->all(), 'performances' => $v->performances->map(app(Capabilities::class)->performance(...))->all(),
            'created_by' => $v->creator?->name, 'created_at' => $v->created_at->toIso8601String(), 'submitted_by' => $v->submitter?->name, 'submitted_at' => $v->submitted_at?->toIso8601String(), 'approved_by' => $v->approver?->name, 'approved_at' => $v->approved_at?->toIso8601String(), 'replaced_at' => $v->replaced_at?->toIso8601String(),
            'can' => ['update' => $v->state->value === 'draft' && $access->works($v->laboratory_id), 'approve' => $v->state->value === 'in_review' && $access->reviews($v->laboratory_id) && ! $own, 'send_back' => $v->state->value === 'in_review' && $access->reviews($v->laboratory_id), 'own' => $own],
        ];
    }
}

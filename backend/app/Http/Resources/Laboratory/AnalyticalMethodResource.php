<?php

namespace App\Http\Resources\Laboratory;

use App\Models\AnalyticalMethod;
use App\Models\MethodAnalyte;
use App\Services\Laboratory\Methods;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/** A published method: a reference, not something that a laboratory can do. @mixin AnalyticalMethod */
class AnalyticalMethodResource extends JsonResource
{
    public const RELATIONS = ['analytes.metal', 'replacedBy:id,organization_id,method_code,name', 'checker:id,name'];

    public function toArray(Request $request): array
    {
        $shared = $this->organization_id === null;
        $request->attributes->has(self::class) || $request->attributes->set(self::class, Methods::mayCatalogue($request->user()));

        return [
            ...$this->only(['id', 'method_code', 'name', 'kind', 'technique', 'publisher', 'published', 'listed_analytes', 'scope_note', 'description', 'source_name', 'source_url']), 'revision' => $this->version, 'version' => $this->row_version, 'shared' => $shared,
            'sample_types' => $this->applicable_sample_types ?? [], 'fractions' => $this->fractions ?? [], 'replaced_by' => $this->replacedBy?->only(['id', 'method_code', 'name']),
            'metals' => $this->analytes->map(fn (MethodAnalyte $a) => [...$a->metal->only(['id', 'symbol', 'name']), 'note' => $a->note])->values()->all(),
            // Names of platform administrators are not for everybody.
            'checked_on' => $this->checked_on?->toDateString(), 'checked_by' => $this->checked_on === null ? null : ($shared ? ($this->checked_by === null ? 'MetalIndex' : 'MetalIndex administrator') : $this->checker?->name),
            'can' => ['update' => ! $shared && $request->attributes->get(self::class)],
        ];
    }
}

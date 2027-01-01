<?php

namespace App\Http\Resources\Laboratory;

use App\Models\InstrumentLog;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/** @mixin InstrumentLog */
class InstrumentLogResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [...$this->only(['id', 'text', 'from_state', 'to_state', 'corrects_id', 'instrument_calibration_id', 'analysis_use_id']), 'kind' => $this->kind->value, 'kind_label' => $this->kind->label(), 'happened_at' => $this->happened_at->toIso8601String(), 'written_at' => $this->created_at->toIso8601String(), 'by' => $this->user?->name];
    }
}

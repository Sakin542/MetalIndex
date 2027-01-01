<?php

namespace App\Http\Resources\Laboratory;

use App\Models\Instrument;
use App\Services\Laboratory\LaboratoryAccess;
use App\Support\Projects\ProjectAccess;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/** Load laboratory, responsible and openPermit.granter. @mixin Instrument */
class InstrumentResource extends JsonResource
{
    public const RELATIONS = ['laboratory', 'responsible:id,name', 'openPermit.granter:id,name'];

    public function toArray(Request $request): array
    {
        $access = LaboratoryAccess::of(ProjectAccess::ofRequest($request));
        $today = $this->laboratory->today();

        return [
            ...$this->only(['id', 'name', 'instrument_code', 'instrument_type', 'manufacturer', 'model', 'serial_number', 'no_serial_reason', 'room', 'calibration_interval_days', 'maintenance_interval_days', 'remarks', 'version', 'last_calibration_result']),
            'laboratory' => $this->laboratory->only(['id', 'name']), 'installed_on' => $this->installed_on?->toDateString(), 'responsible' => $this->responsible?->only(['id', 'name']),
            'state' => $this->operational_status->value, 'next' => array_map(fn ($s) => $s->value, $this->operational_status->next()),
            'calibration_date' => $this->calibration_date?->toDateString(), 'next_calibration_date' => $this->next_calibration_date?->toDateString(), 'maintenance_date' => $this->maintenance_date?->toDateString(), 'next_maintenance_date' => $this->next_maintenance_date?->toDateString(),
            'late' => $this->calibrationIsLate($today), 'maintenance_late' => $this->next_maintenance_date !== null && $this->next_maintenance_date->toDateString() < $today, 'today' => $today,
            'permit' => $this->openPermit === null ? null : ['reason' => $this->openPermit->reason, 'by' => $this->openPermit->granter?->name, 'at' => $this->openPermit->created_at->toIso8601String()],
            'can' => ['manage' => $access->manages($this->laboratory_id), 'work' => $access->works($this->laboratory_id), 'inside' => $access->inside($this->laboratory_id)],
        ];
    }
}

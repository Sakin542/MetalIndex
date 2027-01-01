<?php

namespace App\Http\Resources\Laboratory;

use App\Models\Accreditation;
use App\Models\AccreditationCheck;
use App\Models\AccreditationScopeLine;
use App\Services\Laboratory\Accreditations;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/** As the certificate says it, and what people found on the page of the body. @mixin Accreditation */
class AccreditationResource extends JsonResource
{
    public const RELATIONS = ['laboratory', 'body.checker:id,name', 'creator:id,name', 'lines.metal', 'lines.published:id,organization_id,method_code,name', 'lines.laboratoryMethod', 'lines.enterer:id,name', 'checks.checker:id,name'];

    public function toArray(Request $request): array
    {
        $service = app(Accreditations::class);
        $state = $service->state($this->resource, $this->laboratory->today());

        return [
            ...$this->only(['id', 'laboratory_id', 'standard', 'certificate_number', 'public_url', 'marks', 'note', 'version']), 'body' => self::body($this->body), 'issued_on' => $this->issued_on?->toDateString(), 'expires_on' => $this->expires_on?->toDateString(),
            'state' => $state->value, 'state_label' => $state->label(), 'recheck_on' => $service->recheckOn($this->resource), 'entered_by' => $this->creator?->name, 'entered_at' => $this->created_at->toIso8601String(),
            'lines' => $this->lines->sortBy('id')->map(fn (AccreditationScopeLine $s) => [
                ...$s->only(['id', 'wording', 'range', 'location']), 'metal' => $s->metal->only(['id', 'symbol', 'name']), 'sample_type' => $s->sample_type->value, 'method' => $s->published?->method_code ?? $s->laboratoryMethod?->code, 'in_house' => $s->laboratory_method_id !== null,
                'from_on' => $s->from_on?->toDateString(), 'until_on' => $s->until_on?->toDateString(), 'entered_by' => $s->enterer?->name, 'entered_at' => $s->created_at->toIso8601String(),
            ])->values()->all(),
            'checks' => $this->checks->sortByDesc('id')->map(self::check(...))->values()->all(),
        ];
    }

    /** @return array<string, mixed> */
    public static function check(AccreditationCheck $c): array
    {
        return [...$c->only(['id', 'result', 'url', 'note']), 'checked_on' => $c->checked_on->toDateString(), 'effective_on' => $c->effective_on->toDateString(), 'checked_by' => $c->checker?->name];
    }

    /** @return array<string, mixed> */
    public static function body(\App\Models\AccreditationBody $b): array
    {
        return [...$b->only(['id', 'name', 'short_name', 'country', 'source_name', 'source_url', 'version']), 'checked_on' => $b->checked_on?->toDateString(), 'checked_by' => $b->checker?->name];
    }
}

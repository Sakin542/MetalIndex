<?php

namespace App\Support\Custody;

use App\Enums\TransferState as State;
use App\Models\Attachment;
use App\Models\CustodyProblem;
use App\Models\HeavyMetal;
use App\Models\LaboratoryMember;
use App\Models\SampleTransfer;
use App\Models\SampleTransferItem;
use App\Services\Custody\CustodyAccess;
use App\Services\Custody\Receipts;
use App\Support\Projects\ProjectAccess;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Carbon;

/** A transfer as the pages show it. Contacts, notes and signatures are only for people who work with the samples. */
final class TransferView
{
    public function __construct(private readonly Receipts $receipts) {}

    private function access(): CustodyAccess
    {
        return CustodyAccess::of(ProjectAccess::ofRequest(request()));
    }

    /** What row() needs. @param  Builder<SampleTransfer>  $query  @return Builder<SampleTransfer> */
    public static function load(Builder $query): Builder
    {
        return $query->with(['sender:id,name', 'receiver:id,name', 'toUser:id,name', 'toLaboratory', 'fromLaboratory:id,organization_id,name', 'toPlace:id,organization_id,path', 'project:id,organization_id,name,project_code'])
            ->withCount(['items', 'items as open_count' => fn ($q) => $q->whereNotNull('open_container_id'), 'items as counted_count' => fn ($q) => $q->whereNotNull('counted_at')]);
    }

    /** @return array<string, mixed> */
    public function row(SampleTransfer $t): array
    {
        $a = $this->access()->access;
        $time = fn (?Carbon $at) => $at?->toIso8601String();

        return [
            ...$t->only(['id', 'number', 'version', 'project_id']), 'type' => $t->type->value, 'type_label' => $t->type->label(), 'state' => $t->state->value, 'state_label' => $t->state->label(), 'to_laboratory_receipt' => $t->type->toLaboratory(),
            'project' => $a->seesAll() || $a->roleIn($t->project_id) !== null ? $t->project->only(['id', 'name', 'project_code']) : null,
            'sender' => $t->sender?->only(['id', 'name']), 'receiver' => $t->receiver?->only(['id', 'name']), 'to_user' => $t->toUser?->only(['id', 'name']), 'to_laboratory' => $t->toLaboratory?->only(['id', 'name']), 'from_laboratory' => $t->fromLaboratory?->only(['id', 'name']), 'to_place' => $t->toPlace?->only(['id', 'path']),
            'from_location' => $t->from_location, 'to_location' => $t->to_location, 'sent_at' => $time($t->sent_at), 'planned_departure_at' => $time($t->planned_departure_at), 'planned_arrival_at' => $time($t->planned_arrival_at), 'picked_up_at' => $time($t->picked_up_at), 'completed_at' => $time($t->completed_at),
            'created_at' => $time($t->created_at), 'containers' => $t->items_count, 'open' => $t->open_count, 'counted' => $t->counted_count,
        ];
    }

    /** @return array<string, mixed> */
    public function detail(SampleTransfer $transfer): array
    {
        $t = self::load(SampleTransfer::query())->with(['signatures', 'seals', 'temperatures.user:id,name', 'items.counter:id,name', 'items.decider:id,name', 'items.container' => fn ($q) => $q->with(['sample' => fn ($s) => $s->withTrashed(), 'seals', 'code:id,organization_id,active_container_id,code'])])->findOrFail($transfer->id);
        $access = $this->access();
        $internal = $access->seesInternal($t->project_id, $t->from_laboratory_id, $t->to_laboratory_id);
        $outside = $t->to_laboratory_id !== null && LaboratoryMember::query()->whereNotNull('open_user_id')->where('laboratory_id', $t->to_laboratory_id)->doesntExist();
        [$min, $max] = $t->to_laboratory_id === null ? [null, null] : $this->receipts->range($t->toLaboratory);
        $sees = $access->access->seesAll() || $access->access->roleIn($t->project_id) !== null;

        return [
            ...$this->row($t), ...$t->only(['reason', 'stop_reason', 'transport_method', 'carrier_name', 'tracking_number', 'cooler', 'cooling_method', 'outside_organization', 'warnings', 'warning_reason', 'to_user_id', 'to_laboratory_id', 'to_storage_place_id']),
            'departure_temperature' => $t->departure_temperature === null ? null : (float) $t->departure_temperature, 'internal' => $internal,
            ...($internal ? $t->only(['notes', 'outside_name', 'outside_proof', 'carrier_person', 'carrier_proof']) : array_fill_keys(['notes', 'outside_name', 'outside_proof', 'carrier_person', 'carrier_proof'], null)),
            'metals' => HeavyMetal::query()->whereKey($t->metal_ids ?? [])->orderBy('symbol')->get(['id', 'symbol', 'name'])->map->only(['id', 'symbol', 'name'])->all(),
            'laboratory' => $t->toLaboratory === null ? null : ['id' => $t->toLaboratory->id, 'name' => $t->toLaboratory->name, 'without_account' => $outside, 'number_by_format' => $t->toLaboratory->sample_number_format !== null, 'temperature_min' => $min === null ? null : (float) $min, 'temperature_max' => $max === null ? null : (float) $max],
            'seals' => $t->seals->pluck('number')->all(),
            'temperatures' => $t->temperatures->map(fn ($e) => ['id' => $e->id, 'cooler' => $e->cooler, 'value' => (float) $e->value, 'thermometer' => $e->thermometer, 'measured_at' => $e->measured_at->toIso8601String(), 'is_outside' => $e->is_outside, 'range' => Receipts::words($e->range_min, $e->range_max), 'person' => $e->user->name])->all(),
            'signatures' => $internal ? $t->signatures->map(fn ($s) => ['id' => $s->id, 'role' => $s->role, 'printed_name' => $s->printed_name, 'method' => $s->method, 'has_image' => $s->image_path !== null, 'signed_at' => $s->signed_at->toIso8601String(), 'fingerprint' => $s->fingerprint])->all()
                : $t->signatures->map(fn ($s) => ['id' => $s->id, 'role' => $s->role, 'printed_name' => $s->printed_name, 'has_image' => false, 'signed_at' => $s->signed_at->toIso8601String()])->all(),
            'photos' => Attachment::query()->where('attachable_type', $t->getMorphClass())->where('attachable_id', $t->id)->with('user:id,name')->orderBy('id')->get()->map(fn (Attachment $p) => ['id' => $p->id, 'caption' => $p->description, 'person' => $p->user?->name, 'at' => $p->created_at->toIso8601String()])->all(),
            'items' => $t->items->map(fn (SampleTransferItem $i) => $this->item($i, $internal, $sees))->all(),
            'problems' => CustodyProblem::query()->where('sample_transfer_id', $t->id)->visibleTo($access->access->user)->with(['explainer:id,name', 'container:id,organization_id,number', 'sample:id,organization_id,sample_code'])->orderBy('id')->get()->map(CustodyRecord::problem(...))->all(),
            'can' => $this->can($t, $access, $outside),
        ];
    }

    /** @return array<string, mixed> */
    private function item(SampleTransferItem $i, bool $internal, bool $sees): array
    {
        $c = $i->container;

        return [
            'container_id' => $c->id, 'number' => $c->number, 'type' => $c->type, 'amount' => $c->amount === null ? null : (float) $c->amount, 'unit' => $c->unit, 'preservation_method' => $c->preservation_method, 'preservation_chemical' => $c->preservation_chemical, 'preservation_ph' => $c->preservation_ph === null ? null : (float) $c->preservation_ph,
            'sample_id' => $c->sample_id, 'sample_code' => $c->sample->sample_code, 'sample_type' => $c->sample->sample_type->value, 'status' => $c->sample->status->value, 'holding_ends_at' => $c->sample->holding_ends_at?->toIso8601String(), 'seal_number' => $c->seals->first()?->number,
            'code' => $c->code?->code, 'cooler' => $i->cooler, 'open' => $i->open_container_id !== null, 'counted_at' => $i->counted_at?->toIso8601String(), 'counted_by' => $i->counter?->name, 'result' => $i->result?->value, 'result_label' => $i->result?->label(),
            'condition' => $i->condition?->value, ...$i->only(['seal_state', 'label_readable', 'amount_enough', 'container_correct', 'preservation_ok', 'thermometer', 'temperature_ok', 'holding_minutes_left', 'laboratory_number']),
            'ph' => $i->ph === null ? null : (float) $i->ph, 'arrival_temperature' => $i->arrival_temperature === null ? null : (float) $i->arrival_temperature, 'reason' => $internal ? $i->reason : null, 'decided_by' => $i->decider?->name, 'decided_at' => $i->decided_at?->toIso8601String(),
        ];
    }

    /** For the buttons; the services ask again. @return array<string, bool> */
    private function can(SampleTransfer $t, CustodyAccess $access, bool $outside): array
    {
        $open = $t->completed_at === null;
        $moving = $t->isMoving();
        $own = $t->transferred_by === $access->access->user->getKey() && $access->sends($t->project_id, $t->from_laboratory_id);
        $sender = $own || $access->manages($t->project_id);
        $receiver = $moving && $access->receives($t);

        return [
            'edit' => $own && $t->state === State::Draft, 'send' => $own && $t->state === State::Draft, 'cancel' => $open && $sender && in_array(State::Cancelled, $t->state->next(), true), 'pick_up' => $sender && $t->state === State::Sent,
            'hand_over' => $moving && $sender && $outside, 'accept' => $receiver && ! $t->type->toLaboratory(), 'receive' => $receiver && $t->type->toLaboratory(), 'refuse' => $receiver && in_array(State::Refused, $t->state->next(), true),
            'resolve' => $moving && $sender, 'photo' => ($sender || $receiver) && $open, 'export' => $access->exports($t->project_id), 'explain' => $access->manages($t->project_id),
        ];
    }
}

<?php

namespace App\Services\Custody;

use App\Enums\CustodyState;
use App\Enums\LaboratoryState;
use App\Enums\TransferType;
use App\Models\SampleContainer;
use App\Models\SampleTransfer;
use App\Models\User;
use App\Services\Organizations\OrganizationSettingsService;
use App\Services\Samples\HoldingTimes;
use App\Support\Tenancy\TenantContext;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;

/** What is looked at before a transfer is sent. An error stops it; a warning needs a reason. */
class TransferChecks
{
    /** Containers of one transfer */
    public const MAX = 200;

    public function __construct(private readonly HoldingTimes $holding, private readonly OrganizationSettingsService $settings) {}

    /**
     * @param  Collection<int, SampleContainer>  $containers  With sample, openTransfer, holder, place and code
     * @return array{errors: list<string>, warnings: list<string>, items: array<int, array{errors: list<string>, warnings: list<string>}>}
     */
    public function of(SampleTransfer $t, Collection $containers, User $sender): array
    {
        $items = [];
        foreach ($containers as $c) {
            $items[$c->id] = ['errors' => array_values(array_filter($this->errors($t, $c, $sender))), 'warnings' => array_values(array_filter($this->warnings($t, $c)))];
        }

        return ['errors' => array_values(array_filter([
            $containers->isEmpty() ? 'Add at least one container.' : null, $containers->count() > self::MAX ? 'A transfer can have '.self::MAX.' containers at most.' : null, ...$this->receiver($t, $sender),
        ])), 'warnings' => array_values(array_filter([
            $t->type->toLaboratory() && ($t->metal_ids ?? []) === [] ? 'No analysis is requested.' : null,
            $t->planned_arrival_at?->isPast() ? 'The planned arrival is in the past.' : null,
        ])), 'items' => $items];
    }

    /** @return list<?string> */
    private function receiver(SampleTransfer $t, User $sender): array
    {
        $laboratory = $t->toLaboratory;
        $place = $t->toPlace;

        return match ($t->type) {
            TransferType::Laboratory, TransferType::BetweenLaboratories => [
                $laboratory === null ? 'Choose the laboratory.' : ($laboratory->trashed() || $laboratory->status !== LaboratoryState::Active ? "{$laboratory->name} is {$laboratory->status->value}, so nothing new can be sent there." : null),
                $laboratory !== null && $laboratory->id === $t->from_laboratory_id ? 'The containers are in this laboratory already.' : null,
                $t->type === TransferType::BetweenLaboratories && $t->from_laboratory_id === null ? 'Between laboratories is only for containers that a laboratory has.' : null,
                $t->type === TransferType::Laboratory && $t->from_laboratory_id !== null ? 'These containers are in a laboratory. Choose "Between laboratories" or "Return".' : null,
            ],
            TransferType::Storage => [
                $place === null ? 'Choose the storage place.' : ($place->is_active ? null : "{$place->path} is not in use."),
                $place !== null && $place->laboratory_id !== $t->from_laboratory_id ? 'This storage place is not on the side that has the containers.' : null,
                $place !== null && $place->responsible_id === $sender->id ? 'You are responsible for this storage place. Put the containers there without a transfer.' : null,
            ],
            TransferType::Person, TransferType::Return => [
                $t->to_user_id === null ? 'Choose who receives the containers.' : ($t->to_user_id === $sender->id ? 'You cannot send a transfer to yourself.' : ($this->mayHave($t) ? null : "{$t->toUser->name} cannot receive containers ".($t->type === TransferType::Return || $t->from_laboratory_id === null ? 'of this project.' : 'in this laboratory.'))),
                $t->type === TransferType::Return && $t->from_laboratory_id === null ? 'Return is for containers that a laboratory has.' : null,
            ],
        };
    }

    private function mayHave(SampleTransfer $t): bool
    {
        $access = CustodyAccess::for($t->toUser);
        $laboratory = $t->type === TransferType::Return ? null : $t->from_laboratory_id;

        return $t->toUser->isActive() && $access->access->may('samples.track') && ($laboratory === null ? $access->inTeam($t->project_id) : $access->inLaboratory($laboratory));
    }

    /** @return list<?string> */
    private function errors(SampleTransfer $t, SampleContainer $c, User $sender): array
    {
        $state = $c->custody_state;

        return match (true) {
            $c->trashed() => ['This container was removed.'],
            $state === null => ['Its sample is not collected yet, or nobody wrote down who has it.'],
            $state->isEnded() => ["It is {$state->label()}."],
            $c->open_transfer_id !== null => ["It is in the transfer {$c->openTransfer->number} already."],
            $state === CustodyState::InAnalysis => ['It is in analysis. Return it from the analysis first.'],
            default => [
                $c->holder_id === $sender->id || ($c->storage_place_id !== null && $c->place->responsible_id === $sender->id) ? null : 'You do not have it. '.match (true) {
                    $c->holder_id !== null => "{$c->holder->name} has it.", $c->storage_place_id !== null => "It is stored in {$c->place->path}. Take it out first.", default => "{$c->outside_holder} has it.",
                },
                $c->laboratory_id !== $t->from_laboratory_id ? 'It is not where the other containers are.' : null,
                $state === CustodyState::Rejected && $t->type !== TransferType::Return ? 'It was rejected, so it can only be returned or disposed of.' : null,
                $c->code === null ? 'It has no tracking code.' : null,
            ],
        };
    }

    /** @return list<?string> */
    private function warnings(SampleTransfer $t, SampleContainer $c): array
    {
        $ends = $this->holding->endsAt($c->sample);
        $soon = now()->addHours((int) $this->settings->all(TenantContext::current()->organization())['holding_warning_hours']);
        $when = fn (Carbon $at) => $at->copy()->setTimezone($c->sample->collected_timezone ?? 'UTC')->format('Y-m-d H:i');

        return [
            ($c->code->prints ?? 1) === 0 ? 'Its label was never printed.' : null,
            $c->last_condition?->isProblem() ? "Condition: {$c->last_condition->label()}." : null,
            $c->preservation_method === null ? 'The preservation is not written down.' : $this->holding->mismatch($c->sample, $c),
            $ends === null ? null : match (true) {
                $ends->isPast() => "The holding time ended on {$when($ends)}.",
                $t->planned_arrival_at !== null && $ends->lte($t->planned_arrival_at) => "The holding time ends on {$when($ends)}, before the planned arrival.",
                $ends->lte($soon) => "The holding time ends on {$when($ends)}.", default => null,
            },
            ...array_map(fn (string $metal) => "The holding time of {$metal} is not set.", $this->holding->notSetFor($c->sample)),
        ];
    }
}

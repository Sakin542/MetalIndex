<?php

namespace App\Support\Custody;

use App\Enums\SampleStatus;
use App\Models\AnalysisUse;
use App\Models\CustodyEvent;
use App\Models\CustodyProblem;
use App\Models\Disposal;
use App\Models\HeavyMetal;
use App\Models\Sample;
use App\Models\SampleContainer;
use App\Models\SampleTransfer;
use App\Models\User;
use App\Services\Custody\CustodyAccess;
use App\Services\Organizations\OrganizationSettingsService;
use App\Support\Projects\ProjectAccess;
use App\Support\Tenancy\TenantContext;
use App\Support\Tracking\TrackedContainer;
use Illuminate\Support\Collection;

/** The custody of one sample in one answer: its containers, what is open, and whether the history is as it was written down. */
final class CustodyRecord
{
    public function __construct(private readonly TrackedContainer $present, private readonly TransferView $transfers, private readonly OrganizationSettingsService $settings) {}

    /** @return array<string, mixed> */
    public function of(User $user, Sample $sample): array
    {
        $access = CustodyAccess::of(ProjectAccess::ofRequest(request()));
        $all = $sample->containers()->withTrashed()->get();
        $internal = $access->seesInternal($sample->project_id, ...$all->pluck('laboratory_id')->all());
        $rows = TrackedContainer::load($sample->containers()->withTrashed()->getQuery())->with(['seals.person:id,name'])->orderBy('number')->get();
        $problems = $this->problems($sample);
        $inUse = $all->reject(fn (SampleContainer $c) => $c->trashed());

        return [
            'summary' => SampleState::summary($sample, $inUse->load('openTransfer')), 'completeness' => self::completeness($sample, $inUse, $problems), 'keep_until' => $this->keepUntil($sample),
            'containers' => $rows->map(fn (SampleContainer $c) => [...$this->present->row($c), 'seals' => $c->seals->map(fn ($s) => ['number' => $s->number, 'applied_by' => $s->person->name, 'applied_at' => $s->applied_at->toIso8601String()])->all(),
                'can' => [...$this->present->can($c), 'analyse' => $c->laboratory_id !== null && $access->access->may('samples.review') && $access->inLaboratory($c->laboratory_id), 'release_hold' => $access->manages($sample->project_id)]])->all(),
            'problems' => $problems->map(self::problem(...))->all(),
            'transfers' => TransferView::load(SampleTransfer::query()->visibleTo($user)->whereNotNull('number')->whereHas('items', fn ($q) => $q->whereIn('sample_container_id', $all->modelKeys())))->orderByDesc('id')->get()->map($this->transfers->row(...))->all(),
            'uses' => self::uses(AnalysisUse::query()->whereIn('sample_container_id', $all->modelKeys())), 'disposals' => Disposal::query()->whereIn('sample_container_id', $all->modelKeys())->with(['requester:id,name', 'decider:id,name', 'disposer:id,name', 'container.sample:id,organization_id,sample_code'])->orderByDesc('id')->get()->map(self::disposal(...))->all(),
            'internal' => $internal, 'can' => ['explain' => $access->manages($sample->project_id), 'export' => $access->exports($sample->project_id)],
        ];
    }

    /** @return Collection<int, CustodyProblem> */
    public function problems(Sample $sample): Collection
    {
        return CustodyProblem::query()->where('sample_id', $sample->id)->with(['explainer:id,name', 'container:id,organization_id,number', 'sample:id,organization_id,sample_code'])->orderBy('id')->get();
    }

    /** No score: complete, or what is open. @param  Collection<int, SampleContainer>  $containers  @param  Collection<int, CustodyProblem>  $problems  @return array{complete: bool, open: list<string>} */
    public static function completeness(Sample $sample, Collection $containers, Collection $problems): array
    {
        $none = $sample->status === SampleStatus::Planned ? collect() : $containers->where('custody_sequence', 0);
        $open = [
            ...$none->map(fn (SampleContainer $c) => "Container {$c->number} has no custody entry.")->values(), ...($containers->isEmpty() ? ['The sample has no container.'] : []),
            ...$problems->where('state', 'open')->map(fn (CustodyProblem $p) => $p->kind->label().($p->container === null ? '' : " (container {$p->container->number})").": {$p->detail}")->values(),
        ];

        return ['complete' => $open === [], 'open' => $open];
    }

    /** Compares every entry with its fingerprint. @return list<array{container_id: int, number: int, entries: int, ok: bool, event_id: ?int, sequence: ?int, why: ?string}> */
    public static function verify(Sample $sample): array
    {
        return $sample->containers()->withTrashed()->get()->map(function (SampleContainer $c) {
            // Read as the database has it: nothing of the application between.
            $rows = CustodyEvent::query()->toBase()->where('sample_container_id', $c->id)->orderBy('sequence')->orderBy('id')->get()->map(fn (object $e) => (array) $e);
            $wrong = CustodyChain::firstMismatch($rows, $c->custody_sequence, $c->custody_fingerprint);

            return ['container_id' => $c->id, 'number' => $c->number, 'entries' => $rows->count(), 'ok' => $wrong === null, 'event_id' => $wrong['event_id'] ?? null, 'sequence' => $wrong['sequence'] ?? null, 'why' => $wrong['why'] ?? null];
        })->all();
    }

    /** NULL: the organization set no number of days, or the day of the collection is not known. */
    public function keepUntil(Sample $sample): ?string
    {
        $days = $this->settings->all(TenantContext::current()->organization())['sample_keep_days'];

        return $days === null || $sample->collection_date === null ? null : $sample->collection_date->copy()->addDays((int) $days)->toDateString();
    }

    /** @return array<string, mixed> */
    public static function problem(CustodyProblem $p): array
    {
        return [
            'id' => $p->id, 'kind' => $p->kind->value, 'title' => $p->kind->label(), 'detail' => $p->detail, 'state' => $p->state, 'version' => $p->version, 'found_at' => $p->created_at->toIso8601String(),
            'sample_id' => $p->sample_id, 'sample_code' => $p->sample?->sample_code, 'container_id' => $p->sample_container_id, 'container' => $p->container?->number, 'transfer_id' => $p->sample_transfer_id, 'project_id' => $p->project_id,
            'explanation' => $p->explanation, 'explained_by' => $p->explainer?->name, 'explained_at' => $p->explained_at?->toIso8601String(),
        ];
    }

    /** @return list<array<string, mixed>> */
    public static function uses($query): array
    {
        $uses = $query->with(['taker:id,name', 'ender:id,name', 'container.sample:id,organization_id,sample_code', 'instrument:id,organization_id,name,instrument_code', 'methodVersion.method'])->orderByDesc('id')->limit(200)->get();
        $metals = HeavyMetal::query()->whereKey($uses->pluck('metal_ids')->flatten()->unique())->pluck('symbol', 'id');

        return $uses->map(fn (AnalysisUse $u) => [
            'id' => $u->id, 'container_id' => $u->sample_container_id, 'container' => $u->container->number, 'sample_id' => $u->container->sample_id, 'sample_code' => $u->container->sample->sample_code, 'metals' => array_values(array_map(fn (int $id) => $metals[$id] ?? '?', $u->metal_ids)),
            'taken_by' => $u->taker->only(['id', 'name']), 'taken_at' => $u->taken_at->toIso8601String(), 'reason' => $u->reason, 'outcome' => $u->outcome, 'ended_by' => $u->ender?->name, 'ended_at' => $u->ended_at?->toIso8601String(),
            'amount_used' => $u->amount_used === null ? null : (float) $u->amount_used, 'amount_left' => $u->amount_left === null ? null : (float) $u->amount_left, 'unit' => $u->unit,
            'instrument' => $u->instrument?->only(['id', 'name', 'instrument_code']), 'method' => $u->methodVersion === null ? null : ['id' => $u->methodVersion->laboratory_method_id, 'code' => $u->methodVersion->method->code, 'version' => $u->methodVersion->number], 'late_calibration' => $u->calibration_permit_id !== null,
        ])->all();
    }

    /** @return array<string, mixed> */
    public static function disposal(Disposal $d): array
    {
        $access = CustodyAccess::of(ProjectAccess::ofRequest(request()));
        $own = $d->requested_by === $access->access->user->getKey();
        $manages = $access->manages($d->project_id);
        $c = $d->container;

        return [
            'id' => $d->id, 'state' => $d->state, 'version' => $d->version, 'container_id' => $c->id, 'container' => $c->number, 'sample_id' => $c->sample_id, 'sample_code' => $c->sample->sample_code, 'on_hold' => $c->on_hold, 'reason' => $d->reason,
            'requested_by' => $d->requester->only(['id', 'name']), 'requested_at' => $d->created_at->toIso8601String(), 'decided_by' => $d->decider?->name, 'decided_at' => $d->decided_at?->toIso8601String(), 'decision_note' => $d->decision_note,
            'method' => $d->method, 'disposed_by' => $d->disposer?->name, 'disposed_at' => $d->disposed_at?->toIso8601String(), 'note' => $d->note,
            'can' => ['approve' => $d->state === 'requested' && $manages && ! $own, 'refuse' => in_array($d->state, ['requested', 'approved'], true) && ($manages || $own), 'finish' => $d->state === 'approved' && $access->handles($c)],
        ];
    }
}

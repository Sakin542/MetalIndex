<?php

namespace App\Services\Custody;

use App\Enums\CustodyState as S;
use App\Enums\SampleType;
use App\Enums\TransferState as State;
use App\Enums\TransferType;
use App\Models\CustodyProblem;
use App\Models\Laboratory;
use App\Models\Project;
use App\Models\Sample;
use App\Models\SampleContainer;
use App\Models\SampleTransfer;
use App\Models\StoragePlace;
use App\Models\User;
use App\Services\Organizations\OrganizationSettingsService;
use App\Support\Custody\CustodyRecord;
use App\Support\Custody\TransferView;
use App\Support\Tenancy\TenantContext;
use App\Support\Tracking\ContainerFilter;
use App\Support\Tracking\TrackedContainer;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Validation\Rule;

/** What is open in the custody of a project, of a laboratory, or with one person. Numbers and lists come from the same conditions. */
class CustodyBoard
{
    private const TRANSFERS = ['drafts', 'waiting', 'in_transit', 'late', 'to_receive'];

    private const CONTAINERS = ['to_send', 'in_storage', 'in_analysis', 'holding'];

    public const BOXES = ['to_send', 'drafts', 'waiting', 'in_transit', 'late', 'to_receive', 'in_storage', 'in_analysis', 'problems', 'holding'];

    private const TO_LABORATORY = [TransferType::Laboratory, TransferType::BetweenLaboratories];

    public function __construct(private readonly TrackedContainer $present, private readonly TransferView $transfers, private readonly OrganizationSettingsService $settings) {}

    /** @return array<string, list<mixed>> */
    public static function rules(): array
    {
        return [
            'project_id' => ['nullable', 'integer'], 'sampling_site_id' => ['nullable', 'integer'], 'sample_type' => ['nullable', Rule::enum(SampleType::class)], 'holder' => ['nullable', 'integer'], 'laboratory_id' => ['nullable', 'integer'],
            'state' => ['nullable', Rule::in(array_column(S::cases(), 'value'))], 'from' => ['nullable', 'date_format:Y-m-d'], 'to' => ['nullable', 'date_format:Y-m-d', ...(request()->filled('from') ? ['after_or_equal:from'] : [])],
            'show' => ['nullable', Rule::in(self::BOXES)], 'page' => ['nullable', 'integer', 'min:1'],
        ];
    }

    /** @param  array<string, mixed>  $filter  @return array{counts: array<string, int>, rows: list<array<string, mixed>>, kind: ?string, page: ?LengthAwarePaginator} */
    public function of(User $user, Project|Laboratory $scope, array $filter): array
    {
        $filter = array_filter($filter, fn ($v) => $v !== null && $v !== '');
        $counts = [];
        foreach (self::BOXES as $box) {
            $counts[$box] = $this->query($user, $scope, $box, $filter)->count();
        }
        $show = $filter['show'] ?? null;
        if ($show === null) {
            return ['counts' => $counts, 'rows' => [], 'kind' => null, 'page' => null];
        }
        $kind = self::kind($show);
        $rows = $this->query($user, $scope, $show, $filter);
        $page = match ($kind) {
            'transfer' => TransferView::load($rows)->orderBy('planned_arrival_at')->orderByDesc('id'),
            'container' => TrackedContainer::load($rows)->orderByDesc('sample_containers.sample_id')->orderBy('sample_containers.number'),
            'problem' => $rows->with(['explainer:id,name', 'container:id,organization_id,number', 'sample:id,organization_id,sample_code'])->orderByDesc('id'),
        };
        $page = $page->paginate(25);

        return ['counts' => $counts, 'kind' => $kind, 'page' => $page, 'rows' => $page->getCollection()->map(match ($kind) {
            'transfer' => $this->transfers->row(...), 'container' => $this->present->row(...), 'problem' => CustodyRecord::problem(...)
        })->all()];
    }

    private static function kind(string $box): string
    {
        return match (true) {
            in_array($box, self::TRANSFERS, true) => 'transfer', in_array($box, self::CONTAINERS, true) => 'container', default => 'problem'
        };
    }

    /** @param  array<string, mixed>  $f */
    private function query(User $user, Project|Laboratory $scope, string $box, array $f): Builder
    {
        $containers = fn () => $this->containers($user, $scope, $f);
        $transfers = fn () => $this->transfersOf($user, $scope, $f);
        $laboratory = $scope instanceof Laboratory;

        return match ($box) {
            // In a laboratory: what it rejected has to go back.
            'to_send' => $containers()->whereNull('open_transfer_id')->where('custody_state', $laboratory ? S::Rejected : S::Held)
                ->when(! $laboratory, fn ($q) => $q->where('was_sent', false)),
            'in_storage' => $containers()->whereNotNull('storage_place_id')->whereNotIn('custody_state', S::ENDED),
            'in_analysis' => $containers()->where('custody_state', S::InAnalysis),
            'holding' => tap($containers()->whereNotIn('custody_state', S::ENDED), ContainerFilter::holdingSoon(...)),
            'drafts' => $transfers()->where('state', State::Draft), 'waiting' => $transfers()->where('state', State::Sent), 'in_transit' => $transfers()->where('state', State::InTransit),
            'late' => $this->late($transfers()),
            'to_receive' => $transfers()->whereIn('state', State::MOVING)->whereNull('completed_at')
                ->when($laboratory, fn ($q) => $q->where('to_laboratory_id', $scope->id), fn ($q) => $q->whereNotIn('type', self::TO_LABORATORY)),
            'problems' => CustodyProblem::query()->visibleTo($user)->where('state', 'open')
                ->where(fn (Builder $any) => $any->whereIn('sample_container_id', $containers()->select('sample_containers.id'))->orWhere(fn (Builder $q) => $q->whereNull('sample_container_id')->whereIn('sample_transfer_id', $transfers()->select('sample_transfers.id')))),
        };
    }

    /** Not accepted in time, or not there in time. @param  Builder<SampleTransfer>  $moving */
    public function late(Builder $moving): Builder
    {
        $s = $this->settings->all(TenantContext::current()->organization());

        return $moving->whereIn('state', State::MOVING)->whereNull('completed_at')->where(fn (Builder $any) => $any->where('planned_arrival_at', '<', now('UTC')->subHours((int) $s['transfer_late_hours']))
            ->orWhere(fn (Builder $q) => $q->where('state', State::Sent)->where('sent_at', '<', now('UTC')->subHours((int) $s['transfer_reminder_hours']))));
    }

    /** @param  array<string, mixed>  $f  @return Builder<SampleContainer> */
    private function containers(User $user, Project|Laboratory $scope, array $f): Builder
    {
        $samples = Sample::query()->visibleTo($user);
        $scope instanceof Project && $samples->where('samples.project_id', $scope->id);
        self::samples($samples, $f);

        return SampleContainer::query()->whereIn('sample_containers.sample_id', $samples->select('samples.id'))
            ->when($scope instanceof Laboratory, fn ($q) => $q->where('laboratory_id', $scope->id))->when(isset($f['laboratory_id']), fn ($q) => $q->where('laboratory_id', $f['laboratory_id']))
            ->when(isset($f['holder']), fn ($q) => $q->where('holder_id', $f['holder']))->when(isset($f['state']), fn ($q) => $q->where('custody_state', $f['state']));
    }

    /** @param  array<string, mixed>  $f  @return Builder<SampleTransfer> */
    private function transfersOf(User $user, Project|Laboratory $scope, array $f): Builder
    {
        $all = SampleTransfer::query()->visibleTo($user)->whereNotNull('sample_transfers.number')
            ->when($scope instanceof Project, fn ($q) => $q->where('sample_transfers.project_id', $scope->id))->when(isset($f['project_id']), fn ($q) => $q->where('sample_transfers.project_id', $f['project_id']))
            ->when($scope instanceof Laboratory, fn ($q) => $q->where(fn ($any) => $any->where('to_laboratory_id', $scope->id)->orWhere('from_laboratory_id', $scope->id)))
            ->when(isset($f['laboratory_id']), fn ($q) => $q->where(fn ($any) => $any->where('to_laboratory_id', $f['laboratory_id'])->orWhere('from_laboratory_id', $f['laboratory_id'])))
            ->when(isset($f['holder']), fn ($q) => $q->where('transferred_by', $f['holder']));
        if (array_intersect_key($f, array_flip(['sampling_site_id', 'sample_type', 'from', 'to'])) !== [] || isset($f['state'])) {
            $samples = Sample::query()->withTrashed();
            self::samples($samples, $f);
            $all->whereHas('items.container', fn (Builder $c) => $c->whereIn('sample_containers.sample_id', $samples->select('samples.id'))->when(isset($f['state']), fn ($q) => $q->where('custody_state', $f['state'])));
        }

        return $all;
    }

    /** @param  Builder<Sample>  $samples  @param  array<string, mixed>  $f */
    private static function samples(Builder $samples, array $f): void
    {
        foreach (['project_id', 'sampling_site_id', 'sample_type'] as $column) {
            isset($f[$column]) && $samples->where("samples.{$column}", $f[$column]);
        }
        isset($f['from']) && $samples->whereDate('collection_date', '>=', $f['from']);
        isset($f['to']) && $samples->whereDate('collection_date', '<=', $f['to']);
    }

    /** Everything that is with one person, and what waits for them. @return array<string, mixed> */
    public function mine(User $user): array
    {
        $access = CustodyAccess::for($user);
        $held = SampleContainer::query()->where(fn ($any) => $any->where('holder_id', $user->id)->orWhereIn('storage_place_id', StoragePlace::query()->select('id')->where('responsible_id', $user->id)))->whereNotIn('custody_state', S::ENDED);
        $moving = fn () => SampleTransfer::query()->whereIn('state', State::MOVING)->whereNull('completed_at');
        $waiting = $moving()->where(fn ($any) => $any->where(fn ($q) => $q->where('to_user_id', $user->id)->whereNotIn('type', self::TO_LABORATORY))
            ->when($access->access->may('samples.review'), fn ($q) => $q->orWhere(fn ($l) => $l->whereIn('to_laboratory_id', $access->access->laboratoryIds())->whereIn('type', self::TO_LABORATORY))));
        $transfers = fn (Builder $q) => TransferView::load($q)->orderByDesc('id')->limit(200)->get()->map($this->transfers->row(...))->all();

        return [
            'held_count' => (clone $held)->count(), 'held' => TrackedContainer::load($held)->orderByDesc('sample_id')->orderBy('number')->limit(500)->get()->map($this->present->row(...))->all(),
            'waiting' => $transfers($waiting), 'sent' => $transfers($moving()->where('transferred_by', $user->id)), 'drafts' => $transfers(SampleTransfer::query()->where('state', State::Draft)->where('transferred_by', $user->id)),
        ];
    }
}

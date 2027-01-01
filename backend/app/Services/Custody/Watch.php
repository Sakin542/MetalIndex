<?php

namespace App\Services\Custody;

use App\Enums\CustodyProblemKind as Kind;
use App\Enums\CustodyState;
use App\Enums\TransferState as State;
use App\Models\SampleContainer;
use App\Models\SampleTransfer;
use App\Services\Organizations\OrganizationSettingsService;
use App\Support\Tenancy\TenantContext;
use App\Support\Tracking\ContainerFilter;
use Closure;

/** Looks for what nobody writes down: transfers that are not accepted or late, and containers that were forgotten. */
class Watch
{
    public function __construct(private readonly Ledger $ledger, private readonly Transfers $transfers, private readonly OrganizationSettingsService $settings) {}

    /** @return int How many problems were found now */
    public function run(): int
    {
        $s = $this->settings->all(TenantContext::current()->organization());
        $open = fn () => SampleTransfer::query()->whereIn('state', State::MOVING)->whereNull('completed_at');
        $reminder = (int) $s['transfer_reminder_hours'];
        $late = (int) $s['transfer_late_hours'];

        return $this->remind($open()->where('state', State::Sent)->whereNull('reminded_at')->where('sent_at', '<', now('UTC')->subHours($reminder)), 'reminded_at', Kind::NotAccepted, 'A transfer was not accepted in time', fn (SampleTransfer $t) => "Sent more than {$reminder} hours ago and not accepted yet.")
            + $this->remind($open()->whereNull('late_told_at')->where('planned_arrival_at', '<', now('UTC')->subHours($late)), 'late_told_at', Kind::Late, 'A transfer is late', fn (SampleTransfer $t) => "Its arrival was planned for {$t->planned_arrival_at->format('Y-m-d H:i')} UTC.")
            + $this->gaps();
    }

    private function remind($late, string $column, Kind $kind, string $title, Closure $text): int
    {
        $n = 0;
        foreach ($late->orderBy('id')->limit(500)->get() as $found) {
            $this->ledger->run(null, $found->project_id, function () use ($found, $column, $kind, $title, $text, &$n) {
                $t = SampleTransfer::query()->lockForUpdate()->with('sender')->findOrFail($found->id);
                if (! $t->isMoving() || $t->{$column} !== null) {
                    return; // answered in the meantime
                }
                $t->fill([$column => now()])->save();
                $this->ledger->problem($kind, "{$t->number}: {$text($t)}", "{$kind->value}:{$t->id}", transferId: $t->id, projectId: $t->project_id);
                foreach ($this->transfers->receivers($t)->push($t->sender)->filter()->unique('id') as $person) {
                    $this->transfers->tell($person, $t, 'custody_reminder', $title, $text($t));
                }
                $this->ledger->about('transfer', $t->id, $t->version);
                $n++;
            });
        }

        return $n;
    }

    private function gaps(): int
    {
        $n = 0;
        $rows = SampleContainer::query()->where('custody_state', CustodyState::Held)->whereNull('open_transfer_id');
        ContainerFilter::gaps($rows);
        // Once for each gap: a new entry of the container begins a new one.
        $rows->whereNotExists(fn ($q) => $q->selectRaw('1')->from('custody_problems')->whereColumn('custody_problems.sample_container_id', 'sample_containers.id')->where('kind', Kind::Gap->value)->whereColumn('custody_problems.created_at', '>=', 'sample_containers.last_event_at'));
        foreach ($rows->with('sample')->orderBy('id')->limit(2000)->get()->groupBy('sample.project_id') as $project => $some) {
            $this->ledger->run(null, $project, function () use ($some, &$n) {
                foreach ($this->ledger->lock($some->modelKeys()) as $c) {
                    if ($c->custody_state === CustodyState::Held && $c->last_event_at->lt(now()->subHours(ContainerFilter::gapHours()))) {
                        $this->ledger->problem(Kind::Gap, "{$c->holder?->name} has it, and nothing was written down since {$c->last_event_at->copy()->utc()->format('Y-m-d H:i')} UTC.", Ledger::gapKey($c, $c->last_event_at), $c);
                        $n++;
                    }
                }
            });
        }

        return $n;
    }
}

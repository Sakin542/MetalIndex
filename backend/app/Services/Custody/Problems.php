<?php

namespace App\Services\Custody;

use App\Exceptions\ApiException;
use App\Models\CustodyProblem;
use App\Models\User;
use App\Services\Projects\ProjectHistory;
use App\Services\Tracking\TrackingLive;

/** Saying why something in the custody history is as it is. The problem stays where it is. */
class Problems
{
    public function __construct(private readonly Ledger $ledger, private readonly ProjectHistory $history) {}

    public function explain(User $actor, CustodyProblem $problem, string $text, int $version): CustodyProblem
    {
        return $this->ledger->run($actor, $problem->project_id, function () use ($actor, $problem, $text, $version) {
            CustodyAccess::for($actor)->manages($problem->project_id) || CustodyAccess::refuse('Only a Project Manager can explain a problem.');
            $p = CustodyProblem::query()->lockForUpdate()->with(['container.sample', 'transfer'])->findOrFail($problem->id);
            $p->requireVersion($version);
            $p->state === 'open' || throw new ApiException('This problem is explained already.', 409, errorCode: 'problem_explained');
            $p->fill(['state' => 'explained', 'explained_by' => $actor->id, 'explained_at' => now(), 'explanation' => $text])->save();
            $about = $p->container?->sample ?? $p->transfer;
            $this->history->add($about, 'custody_problem_explained', "Explained: {$p->kind->label()}".($p->container === null ? '' : ' ('.Ledger::name($p->container).')'), null, null, $text);
            $p->sample_id === null ? $this->ledger->about('transfer', $p->sample_transfer_id, TrackingLive::now()) : $this->ledger->about('custody', $p->sample_id, TrackingLive::now());

            return $p;
        });
    }
}

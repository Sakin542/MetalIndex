<?php

namespace App\Console\Commands;

use App\Enums\SampleStatus;
use App\Models\Organization;
use App\Models\Project;
use App\Models\Sample;
use App\Models\User;
use App\Services\Custody\CustodyAccess;
use App\Services\Custody\Ledger;
use App\Services\Custody\SampleCustody;
use App\Services\Projects\ProjectTransaction;
use App\Support\Tenancy\TenantContext;
use Illuminate\Console\Command;
use Illuminate\Support\Collection;

/**
 * The first custody entry of samples from before STEP 17, only from what their field record says.
 * Without --apply nothing is written. It can be run again: a container that has an entry is left alone.
 */
class CustodyStartCommand extends Command
{
    protected $signature = 'metalindex:custody-start {--apply : Write the entries; without it they are only shown} {--by= : E-mail of the Project Manager or administrator who answers for the entries}';

    protected $description = 'Create the first custody entry of samples that were collected before the chain of custody';

    public function handle(): int
    {
        $by = $this->option('apply') ? User::query()->where('email', (string) $this->option('by'))->first() : null;
        if ($this->option('apply') && $by === null) {
            $this->error('Say who answers for the entries: --by=<e-mail of a Project Manager or administrator>.');

            return self::INVALID;
        }
        $rows = $left = [];
        foreach (Organization::query()->pluck('id') as $id) {
            TenantContext::current()->run($id, function () use ($by, &$rows, &$left) {
                // A new one for each organization: it remembers what it waits to send.
                app()->forgetInstance(Ledger::class);
                app(Ledger::class)->together(function () use ($by, &$rows, &$left) {
                    Sample::query()->whereNotIn('status', [SampleStatus::Planned, SampleStatus::Cancelled])
                    ->whereHas('containers', fn ($q) => $q->where('custody_sequence', 0)->whereNull('parent_id'))->with(['collector:id,name'])->withCount(['containers as waiting' => fn ($q) => $q->where('custody_sequence', 0)])
                    ->chunkById(200, function (Collection $samples) use ($by, &$rows, &$left) {
                        foreach ($samples as $sample) {
                            $why = self::missing($sample) ?? ($by !== null && ! CustodyAccess::for($by)->manages($sample->project_id) ? "{$by->name} does not manage this project" : null);
                            if ($why !== null) {
                                $left[] = [$sample->sample_code, $sample->status->label(), $why];

                                continue;
                            }
                            $rows[] = [$sample->sample_code, $sample->waiting, $sample->collector->name, $sample->collected_at->copy()->utc()->format('Y-m-d H:i').' UTC'];
                            $by === null || ProjectTransaction::locked($sample->project_id, fn (Project $project) => app(SampleCustody::class)->sync($by, $project, $sample->fresh()));
                        }
                    });
                });
            });
        }
        $rows === [] || $this->table(['Sample', 'Containers', 'Collected by', 'Collected at'], $rows);
        if ($left !== []) {
            $this->warn('Nothing is written for these samples:');
            $this->table(['Sample', 'Status', 'Why'], $left);
        }
        $count = array_sum(array_column($rows, 1));
        $this->info($by === null ? "{$count} first entries can be created. Run it with --apply --by=<e-mail> to write them." : "{$count} first entries created.");

        return self::SUCCESS;
    }

    /** What the record does not say. Nothing is guessed. */
    private static function missing(Sample $sample): ?string
    {
        return match (true) {
            $sample->collected_by === null => 'The collector is missing',
            $sample->collected_at === null => 'The time of the collection is missing',
            ! SampleCustody::canBegin($sample) => 'It was handed over already, and nobody wrote down to whom',
            default => null,
        };
    }
}

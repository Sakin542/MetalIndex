<?php

namespace App\Services\Tracking;

use App\Exceptions\ApiException;
use App\Models\Instrument;
use App\Models\Project;
use App\Models\Sample;
use App\Models\SampleContainer;
use App\Models\TrackingCode;
use App\Models\User;
use App\Policies\RecordPolicy;
use App\Services\Access\ActivityLogger;
use App\Services\Projects\ProjectHistory;
use App\Services\Projects\ProjectTransaction;
use App\Support\Projects\ProjectAccess;
use App\Support\Tenancy\TenantContext;
use App\Support\Tracking\CodeFormat;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/** Makes, links and replaces the codes of containers. */
class TrackingCodes
{
    public function __construct(private readonly TrackingLive $live, private readonly ProjectHistory $history, private readonly ActivityLogger $activity) {}

    /** A new container gets its code in the same transaction. */
    public function give(SampleContainer $container, ?Sample $sample = null): TrackingCode
    {
        $sample ??= $container->sample()->withTrashed()->firstOrFail();
        $code = $this->make(['project_id' => $sample->project_id, 'sample_container_id' => $container->id, 'active_container_id' => $container->id, 'status' => TrackingCode::ACTIVE, 'created_by' => Auth::id()]);
        $this->live->note($sample->project_id, 'code', $sample->id, TrackingLive::now());

        return $code;
    }

    /** The label of an instrument. The one it has is only replaced with a reason. */
    public function giveInstrument(Instrument $instrument, User $actor, ?string $replace = null): TrackingCode
    {
        $old = $instrument->code()->first();
        if ($old !== null && $replace === null) {
            return $old;
        }
        $old === null || $old->forceFill(['status' => TrackingCode::REPLACED, 'active_instrument_id' => null, 'replaced_by' => $actor->id, 'replaced_at' => now(), 'replace_reason' => $replace])->save();

        return $this->make(['instrument_id' => $instrument->id, 'active_instrument_id' => $instrument->id, 'status' => TrackingCode::ACTIVE, 'created_by' => $actor->id]);
    }

    /** Containers from before STEP 15. Doing it again only adds what is missing. @return int How many were made */
    public function giveMissing(): int
    {
        $made = 0;
        $this->live->group(function () use (&$made) {
            // "chunkById" and not "chunk": containers leave the list when they get their code.
            SampleContainer::query()->whereDoesntHave('codes')->with(['sample' => fn ($q) => $q->withTrashed()])->chunkById(200, function ($containers) use (&$made) {
                DB::transaction(function () use ($containers, &$made) {
                    foreach ($containers as $container) {
                        $this->give($container, $container->sample);
                        $made++;
                    }
                });
            });
        });
        $made === 0 || $this->activity->log('samples', 'tracking_codes_created', "Created tracking codes for {$made} containers");

        return $made;
    }

    /** Codes without a container, for labels that are printed first. @return list<TrackingCode> */
    public function unused(Project $project, User $actor, int $batchId, int $count): array
    {
        return array_map(fn () => $this->make(['project_id' => $project->id, 'status' => TrackingCode::UNUSED, 'label_batch_id' => $batchId, 'created_by' => $actor->id]), range(1, $count));
    }

    /** Puts a pre-printed label on a container. */
    public function link(User $actor, SampleContainer $container, string $text, ?string $reason): TrackingCode
    {
        return $this->change($actor, $container, 'create', function (Sample $sample, SampleContainer $container) use ($actor, $text, $reason) {
            $code = $this->free($sample, $text);
            $old = $container->code()->first();
            // A code that nobody printed can go without a word; a label that is on a bottle somewhere cannot.
            if ($old !== null && $old->prints > 0) {
                RecordPolicy::managesCodes(ProjectAccess::for($actor), $sample->project_id) || throw new ApiException('This container has a printed label already. Only a Project Manager can replace its code.', 403, errorCode: 'label_exists');
                trim((string) $reason) !== '' || throw ValidationException::withMessages(['reason' => ['This container has a printed label already. Say why its code is replaced.']]);
            }
            $old === null || $this->retire($old, $actor, $reason ?? 'A pre-printed label was used.');
            $this->attach($code, $container, $actor);
            $this->said($sample, $container, 'tracking_code_linked', 'Linked a pre-printed label to', $code, $reason);

            return $code;
        });
    }

    /** The label was lost, damaged or copied. The new code is made here, or is a pre-printed one. */
    public function replace(User $actor, TrackingCode $code, string $reason, ?string $with): TrackingCode
    {
        $container = $code->container ?? throw ApiException::conflict('This code is not linked to a container, so there is nothing to replace.');

        return $this->change($actor, $container, 'update', function (Sample $sample, SampleContainer $container) use ($actor, $code, $reason, $with) {
            $code = TrackingCode::query()->findOrFail($code->id);
            $code->status === TrackingCode::ACTIVE || throw new ApiException('This code was replaced already.', 409, errorCode: 'code_replaced');
            $new = $with === null ? null : $this->free($sample, $with);
            $this->retire($code, $actor, $reason);
            $new === null ? $new = $this->give($container, $sample) : $this->attach($new, $container, $actor);
            $this->said($sample, $container, 'tracking_code_replaced', 'Replaced the code of', $new, $reason);

            return $new;
        }, $code);
    }

    private function change(User $actor, SampleContainer $container, string $ability, \Closure $change, ?TrackingCode $code = null): TrackingCode
    {
        $sample = $container->sample()->firstOrFail();

        return ProjectTransaction::run($actor, $sample->project, $ability, function () use ($sample, $container, $change) {
            $container = SampleContainer::query()->find($container->id) ?? throw ApiException::conflict('This container was removed.');
            $new = $change($sample, $container);
            $this->live->note($sample->project_id, 'code', $sample->id, TrackingLive::now());

            return $new;
        }, $code ?? (new TrackingCode)->fill(['project_id' => $sample->project_id]));
    }

    /** An unused code of the project; the same answer when it does not exist. */
    private function free(Sample $sample, string $text): TrackingCode
    {
        $code = CodeFormat::read($text);
        $code = $code === null ? null : TrackingCode::query()->where('project_id', $sample->project_id)->where('code', $code)->first();
        $code !== null || throw ValidationException::withMessages(['code' => ['This is not a pre-printed label of this project.']]);
        $code->status === TrackingCode::UNUSED || throw new ApiException('This label is linked to a container already. Use another one.', 409, errorCode: 'code_used');

        return $code;
    }

    private function attach(TrackingCode $code, SampleContainer $container, User $actor): void
    {
        $code->fill(['status' => TrackingCode::ACTIVE, 'sample_container_id' => $container->id, 'active_container_id' => $container->id, 'linked_by' => $actor->id, 'linked_at' => now()])->save();
    }

    private function retire(TrackingCode $code, User $actor, string $reason): void
    {
        $code->forceFill(['status' => TrackingCode::REPLACED, 'active_container_id' => null, 'replaced_by' => $actor->id, 'replaced_at' => now(), 'replace_reason' => $reason])->save();
    }

    private function said(Sample $sample, SampleContainer $container, string $action, string $what, TrackingCode $new, ?string $reason): void
    {
        $this->history->add($sample, $action, "{$what} container {$container->number} of {$sample->sample_code}", null, ['code' => $new->code], $reason);
    }

    /** @param  array<string, mixed>  $values */
    private function make(array $values): TrackingCode
    {
        for ($try = 1; ; $try++) {
            try {
                // In a savepoint, so that a code that exists by chance does not end the transaction around it.
                return DB::transaction(fn () => TrackingCode::query()->create([...$values, 'code' => CodeFormat::make()]));
            } catch (UniqueConstraintViolationException $e) {
                $try < 5 || throw $e;
            }
        }
    }

    public static function forEveryOrganization(iterable $ids): int
    {
        $made = 0;
        foreach ($ids as $id) {
            $made += TenantContext::current()->run($id, fn () => app(self::class)->giveMissing());
        }

        return $made;
    }
}

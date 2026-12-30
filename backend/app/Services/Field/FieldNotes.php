<?php

namespace App\Services\Field;

use App\Exceptions\ApiException;
use App\Models\FieldNote;
use App\Models\Project;
use App\Models\Sample;
use App\Models\SamplingSite;
use App\Models\SamplingVisit;
use App\Models\User;
use App\Services\Projects\ProjectHistory;
use App\Services\Projects\ProjectTransaction;
use App\Services\Research\Notifier;
use App\Support\Field\FieldText;
use App\Support\Projects\ProjectAccess;
use Illuminate\Support\Carbon;
use Illuminate\Validation\ValidationException;

/**
 * Notes of a visit. The author changes their own until the visit is signed; then a correction
 * that is linked to it can be added. The text is not copied into the history.
 */
class FieldNotes
{
    public function __construct(private readonly ProjectHistory $history, private readonly FieldLive $live, private readonly Notifier $notifier) {}

    /**
     * A new note, or a change to one.
     *
     * @param  array{kind: string, body: ?string, choices: ?array<string, list<string>>, mark: ?string, version: ?int}  $values
     */
    public function save(User $actor, SamplingVisit $visit, string $uuid, array $values, Carbon $at, ?FieldNote $parent = null, ?SamplingSite $site = null, ?Sample $sample = null): FieldNote
    {
        $kind = $values['kind'];
        $body = FieldText::clean($values['body'] ?? null);
        $choices = array_filter($values['choices'] ?? []) ?: null;

        // A comment on a problem is an answer of whoever looks after the project.
        return ProjectTransaction::run($actor, $visit->plan->project, $kind === 'comment' ? 'manageField' : 'collect', function (Project $project, SamplingVisit $visit) use ($actor, $uuid, $values, $kind, $body, $choices, $at, $parent, $site, $sample) {
            $note = FieldNote::query()->where('uuid', $uuid)->lockForUpdate()->first();
            if ($note === null) {
                $kind === 'note' ? $visit->requireUnlocked() : ($parent?->sampling_visit_id === $visit->id && $parent->kind === 'note' || throw ValidationException::withMessages(['parent' => ['Choose the note this is about.']]));
                $kind !== 'correction' || $visit->locked_at !== null || throw ApiException::conflict('The visit is not signed yet, so the note itself can be changed.');
                $body !== null || ($kind === 'note' && $choices !== null) || throw ValidationException::withMessages(['body' => ['Write something, or choose something from the lists.']]);
                $note = new FieldNote(['project_id' => $project->id, 'sampling_visit_id' => $visit->id, 'uuid' => $uuid, 'kind' => $kind, 'parent_id' => $parent?->id, 'user_id' => $actor->id, 'written_at' => $at->copy()->utc(),
                    'sampling_site_id' => $parent?->sampling_site_id ?? $site?->id, 'sample_id' => $parent?->sample_id ?? $sample?->id]);
            } else {
                $note->sampling_visit_id === $visit->id && $note->user_id === $actor->id || throw ApiException::forbidden('Only the author can change a note.');
                // Sent again after the answer got lost.
                if ($note->body === $body && $note->choices == $choices && $note->mark === ($values['mark'] ?? null)) {
                    return $note;
                }
                $visit->requireUnlocked();
                $note->kind === 'note' || throw ApiException::conflict('A correction or a comment stays as it is. Add another one.');
                $note->requireVersion((int) ($values['version'] ?? 0));
            }
            $wasProblem = $note->mark === 'problem';
            $isNew = ! $note->exists;
            $note->fill(['body' => $body, 'choices' => $choices, 'mark' => $kind === 'note' ? $values['mark'] ?? null : null])->save();
            $where = $note->sample_id !== null ? $sample ?? Sample::query()->withTrashed()->find($note->sample_id) : ($note->sampling_site_id !== null ? $site ?? SamplingSite::query()->find($note->sampling_site_id) : null);
            $what = ['note' => 'field note', 'correction' => 'correction of a field note', 'comment' => 'comment on a problem'][$kind];
            $this->history->add($where ?? $visit->plan, 'field_note_'.($isNew ? 'added' : 'changed'), ($isNew ? 'Added' : 'Changed')." a {$what} in the visit of {$visit->start_date->toDateString()}");
            $this->live->note($visit, 'note');
            $note->mark === 'problem' && ! $wasProblem && $this->tell($actor, $project, $visit, $note);
            $kind === 'comment' && $parent->user_id !== $actor->id && $this->notifier->send($parent->user()->firstOrFail(), 'field_problem', "{$actor->name} commented on your problem", mb_substr((string) $body, 0, 200), "/dashboard/field/visits/{$visit->id}");

            return $note;
        }, $visit);
    }

    /** A problem is solved, or not after all: the managers, and who wrote it. */
    public function close(User $actor, SamplingVisit $visit, FieldNote $note, bool $closed): FieldNote
    {
        $manages = ProjectAccess::for($actor)->manages($note->project_id);

        return ProjectTransaction::run($actor, $visit->plan->project, $manages ? 'manageField' : 'collect', function (Project $project, SamplingVisit $visit) use ($actor, $note, $closed, $manages) {
            $note = $visit->fieldNotes()->findOrFail($note->id);
            $note->mark === 'problem' || throw ApiException::conflict('This note is not marked as a problem.');
            $manages || $note->user_id === $actor->id || throw ApiException::forbidden('Only its author or a Project Manager can do this.');
            if (($note->closed_at !== null) !== $closed) {
                $note->forceFill(['closed_at' => $closed ? now() : null, 'closed_by' => $closed ? $actor->id : null])->save();
                $this->history->add($visit->plan, $closed ? 'field_problem_solved' : 'field_problem_opened', ($closed ? 'Marked a problem as solved' : 'Opened a problem again')." in the visit of {$visit->start_date->toDateString()}");
                $this->live->note($visit, 'note');
            }

            return $note;
        }, $visit);
    }

    private function tell(User $actor, Project $project, SamplingVisit $visit, FieldNote $note): void
    {
        foreach ($project->activeManagers()->whereKeyNot($actor->id)->get() as $manager) {
            $this->notifier->send($manager, 'field_problem', "{$actor->name} reported a problem in the field", mb_substr($note->body ?? implode(', ', str_replace('_', ' ', array_merge(...array_values($note->choices ?? [])))), 0, 200), "/dashboard/field/visits/{$visit->id}");
        }
    }
}

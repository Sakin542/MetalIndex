<?php

namespace App\Services\Sites;

use App\Enums\SiteNoteCategory;
use App\Exceptions\ApiException;
use App\Models\Project;
use App\Models\SamplingSite;
use App\Models\SiteNote;
use App\Models\User;
use App\Policies\RecordPolicy;
use App\Services\Projects\ProjectHistory;
use App\Services\Projects\ProjectTransaction;
use App\Support\Projects\ProjectAccess;

/**
 * Notes of a site. The author edits a note; managers pin and remove them. The text is not
 * copied into the history: an "internal" action says that viewers do not see the entry.
 */
class SiteNotes
{
    public function __construct(private readonly ProjectHistory $history) {}

    /** @param  array{category: string, body: string, is_pinned?: bool}  $values */
    public function add(User $actor, SamplingSite $site, array $values): SiteNote
    {
        return ProjectTransaction::run($actor, $site->project, 'update', function (Project $project, SamplingSite $site) use ($actor, $values) {
            SiteService::requireNotArchived($site);
            $note = new SiteNote([...$values, 'sampling_site_id' => $site->getKey(), 'author_id' => $actor->getKey()]);
            $note->save();
            $this->log($site, $note, 'added', "Added a note ({$this->name($note->category)})");

            return $note;
        }, $site);
    }

    /** @param  array<string, mixed>  $values */
    public function change(User $actor, SamplingSite $site, SiteNote $note, array $values): SiteNote
    {
        return ProjectTransaction::run($actor, $site->project, 'update', function (Project $project, SamplingSite $site) use ($actor, $note, $values) {
            SiteService::requireNotArchived($site);
            $note = $site->notes()->findOrFail($note->getKey());
            $can = self::abilities(ProjectAccess::for($actor), $note);
            $can['update'] || (array_keys($values) === ['is_pinned'] && $can['pin']) || throw ApiException::forbidden('Only the author can edit a note.');

            $was = $note->category;
            $note->fill($values);
            if (! $note->isDirty()) {
                return $note;
            }
            $note->isDirty(['body', 'category']) && $note->edited_at = now();
            $what = $note->isDirty(['body', 'category']) ? 'Edited' : ($note->is_pinned ? 'Pinned' : 'Unpinned');
            $note->save();
            $this->log($site, $note, 'changed', "{$what} a note ({$this->name($note->category)})", $was);

            return $note;
        }, $site);
    }

    public function remove(User $actor, SamplingSite $site, SiteNote $note): void
    {
        ProjectTransaction::run($actor, $site->project, 'delete', function (Project $project, SamplingSite $site) use ($note) {
            SiteService::requireNotArchived($site);
            $note = $site->notes()->with('author:id,name')->findOrFail($note->getKey());
            $note->delete();
            $this->log($site, $note, 'removed', "Removed a note of {$note->author->name} ({$this->name($note->category)})");
        }, $site);
    }

    /** @return array{update: bool, pin: bool, delete: bool} */
    public static function abilities(ProjectAccess $access, SiteNote $note): array
    {
        ['update' => $update, 'delete' => $delete] = app(RecordPolicy::class)->abilities($access, $note);
        $own = $update && $note->author_id === $access->user->getKey();

        return ['update' => $own, 'pin' => $own || $delete, 'delete' => $delete];
    }

    private function log(SamplingSite $site, SiteNote $note, string $what, string $description, ?SiteNoteCategory $was = null): void
    {
        $internal = array_filter([$note->category, $was], fn (?SiteNoteCategory $c) => in_array($c, SiteNoteCategory::INTERNAL, true)) !== [];
        $this->history->add($site, ($internal ? 'site_internal_note_' : 'site_note_').$what, "{$description} on {$site->site_code}");
    }

    private function name(SiteNoteCategory $category): string
    {
        return strtolower($category->label());
    }
}

<?php

namespace App\Http\Controllers\Api\V1\Research;

use App\Exceptions\ApiException;
use App\Http\Controllers\Controller;
use App\Models\Project;
use App\Models\User;
use App\Services\Access\ActivityLogger;
use App\Support\Projects\ProjectAccess;
use App\Support\Research\Module;
use App\Support\Research\Present;
use App\Support\Research\ResearchModules;
use App\Support\Research\Workflow;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\Request;
use Illuminate\Support\Str;

/** What all controllers of the research modules share: who is asking, and which records they see. */
abstract class ResearchController extends Controller
{
    private const ACCESS = 'project_access';

    public function __construct(protected readonly ActivityLogger $activity) {}

    protected function user(): User
    {
        return request()->user();
    }

    /** One object per request: it remembers the projects and roles it looked up. */
    protected function access(bool $fresh = false): ProjectAccess
    {
        $attributes = request()->attributes;

        if ($fresh || ! $attributes->has(self::ACCESS)) {
            $attributes->set(self::ACCESS, ProjectAccess::for($this->user()));
        }

        return $attributes->get(self::ACCESS);
    }

    /** A support visit may look at everything; writing is already refused by the middleware. */
    protected function requireView(?string ...$permissions): void
    {
        foreach ($permissions as $permission) {
            if ($permission === null || $this->access()->organization->support !== null || $this->access()->may($permission)) {
                return;
            }
        }

        throw ApiException::forbidden('Your role does not allow this.');
    }

    protected function requirePermission(string $permission): void
    {
        $this->access()->may($permission) || throw ApiException::forbidden('Your role does not allow this.');
    }

    /** A record this person can see, or the same 404 as for one that does not exist. */
    protected function find(string $module, int $id): Model
    {
        $module = ResearchModules::get($module);

        return $module->query($this->access())->with($module->with)->findOrFail($id);
    }

    /** The project of a request to calculate, import or report; the person must work in it. */
    protected function workingProject(Request $request): Project
    {
        $id = $request->validate(['project_id' => ['required', 'integer']])['project_id'];
        $project = Project::query()->visibleTo($this->user())->findOrFail($id);
        $this->access()->worksIn($project->id) || throw ApiException::forbidden('You do not work in this project.');

        return $project;
    }

    /** @return array<string, mixed> */
    protected function present(Module $module, Model $record): array
    {
        return Present::row($record->loadMissing($module->with), new Workflow($this->access()));
    }

    /** Afterwards every detail is read again, so the answer is what is saved. @return array<string, mixed> */
    protected function reload(string $name, Model $record): array
    {
        $this->access(fresh: true);
        $module = ResearchModules::get($name);

        return $this->present($module, $record->newQuery()->with($module->with)->findOrFail($record->getKey()));
    }

    /** @param  array<string, mixed>|null  $new */
    protected function log(Model $record, string $what, ?array $old = null, ?array $new = null, ?string $reason = null): void
    {
        $label = Str::headline($record->getMorphClass());
        $name = $record->getAttributes()['name'] ?? $record->getAttributes()['title'] ?? $record->getAttributes()['sample_code'] ?? $record->getAttributes()['site_name'] ?? '#'.$record->getKey();
        // Titles of private notes stay private in the log as well.
        $name = ($record->getAttributes()['is_private'] ?? false) ? '(private)' : $name;

        $this->activity->log('research', $record->getMorphClass().'_'.$what, "{$label} {$name}: ".str_replace('_', ' ', $what), $record, $old, $new, $reason);
    }
}

<?php

namespace App\Services\Sites;

use App\Enums\EnvironmentalMedium;
use App\Enums\SiteStatus;
use App\Enums\SiteType;
use App\Exceptions\ApiException;
use App\Http\Responses\ApiResponse;
use App\Models\Attachment;
use App\Models\Project;
use App\Models\SamplingSite;
use App\Models\SiteDepth;
use App\Models\User;
use App\Services\Projects\ProjectHistory;
use App\Services\Projects\ProjectTransaction;
use App\Support\Sites\SiteRules;
use App\Support\Tenancy\TenantContext;
use App\Support\Tenancy\TenantFiles;
use Illuminate\Http\Exceptions\HttpResponseException;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/** Everything that happens to a sampling site itself: register, change, depths, archive, restore, delete. */
class SiteService
{
    private const COORDINATES = ['latitude' => 0, 'longitude' => 0, 'coordinate_source' => 0, 'coordinate_accuracy' => 0, 'coordinates_captured_at' => 0];

    public function __construct(private readonly ProjectHistory $history) {}

    /** @param  array<string, mixed>  $values  See SiteRules::columns()  @param  list<array<string, mixed>>  $depths */
    public function register(User $actor, Project $project, array $values, array $depths): SamplingSite
    {
        return ProjectTransaction::run($actor, $project, 'create', fn (Project $project) => $this->add($actor, $project, $values, $depths, 'site_registered', 'Registered the site'),
            (new SamplingSite)->fill(['project_id' => $project->getKey()]));
    }

    /**
     * Call it inside ProjectTransaction only: the locked row of the project makes sure that
     * two sites never get the same ID.
     *
     * @param  array<string, mixed>  $values
     * @param  list<array<string, mixed>>  $depths
     */
    public function add(User $actor, Project $project, array $values, array $depths, string $action, string $what, ?string $importKey = null): SamplingSite
    {
        $site = (new SamplingSite)->fill($values);
        $site->project_id = $project->getKey();
        $site->created_by = $actor->getKey();
        $site->import_key = $importKey;
        $site->country ??= $project->studyArea()->value('country') ?? TenantContext::current()->organization()->country;
        $this->fitType($site);
        $site->site_code = $this->nextCode($project);

        [, $new] = $this->history->changes($site);
        $site->save();
        $this->replaceDepths($site, $depths);
        $this->history->add($site, $action, "{$what} {$site->site_code} {$site->site_name}", null, array_filter([...$new, 'planned_depths' => $this->describe($site)]));

        return $site;
    }

    /**
     * @param  array<string, mixed>  $values
     * @param  list<array<string, mixed>>|null  $depths  null: leave them as they are
     */
    public function update(User $actor, SamplingSite $site, array $values, ?array $depths, int $version, ?string $reason, bool $removeDetails): SamplingSite
    {
        return $this->change($actor, $site, 'update', function (SamplingSite $site) use ($values, $depths, $version, $reason, $removeDetails) {
            $site->requireVersion($version);
            $kept = array_filter([...($site->details ?? []), 'type_description' => $site->type_description]);
            $site->fill($values);
            $this->fitType($site, $removeDetails ? null : $kept);
            $moved = $site->isDirty(['latitude', 'longitude']);
            if ($moved && ($reason ?? '') === '' && $site->samples()->withTrashed()->exists()) {
                throw ValidationException::withMessages(['reason' => ['This site already has samples. Say why its coordinates change; the old ones are kept in the history.']]);
            }

            [$before, $after] = $this->history->changes($site);
            if ($depths !== null) {
                $old = $this->describe($site);
                $this->replaceDepths($site, $depths);
                $new = $this->describe($site);
                $old === $new || [$before['planned_depths'], $after['planned_depths']] = [$old, $new];
            }
            if ($before === [] && $after === [] && ! $site->isDirty()) {
                return;
            }
            $site->version++; // also when only the depths changed
            $site->save();

            $rest = $moved ? self::COORDINATES : [];
            $moved && $this->history->add($site, 'site_moved', "Changed the coordinates of {$site->site_code} {$site->site_name}", array_intersect_key($before, $rest), array_intersect_key($after, $rest), $reason);
            [$before, $after] = [array_diff_key($before, $rest), array_diff_key($after, $rest)];
            $before === [] && $after === [] || $this->history->add($site, 'site_updated', "Changed the site {$site->site_code} {$site->site_name}", $before, $after, $moved ? null : $reason);
        });
    }

    /** @param  list<array<string, mixed>>  $depths */
    public function saveDepths(User $actor, SamplingSite $site, array $depths, int $version): SamplingSite
    {
        return $this->update($actor, $site, [], $depths, $version, null, false);
    }

    public function archive(User $actor, SamplingSite $site, ?string $reason): SamplingSite
    {
        return $this->change($actor, $site, 'delete', function (SamplingSite $site) use ($reason) {
            $site->status_before_archive = $site->site_status;
            $site->site_status = SiteStatus::Archived;
            $site->save();
            $this->history->add($site, 'site_archived', "Archived the site {$site->site_code} {$site->site_name}", reason: $reason);
        });
    }

    public function restore(User $actor, SamplingSite $site): SamplingSite
    {
        return ProjectTransaction::run($actor, $site->project, 'delete', function (Project $project, SamplingSite $site) {
            $site->site_status === SiteStatus::Archived || throw ApiException::conflict('This site is not archived.');
            $site->site_status = $site->status_before_archive ?? SiteStatus::Inactive;
            $site->status_before_archive = null;
            $site->save();
            $this->history->add($site, 'site_restored', "Restored the site {$site->site_code} {$site->site_name}");

            return $site;
        }, $site);
    }

    /** Only a site without samples; every other one is archived. Its ID is never given again. */
    public function delete(User $actor, SamplingSite $site, string $code): void
    {
        ProjectTransaction::run($actor, $site->project, 'delete', function (Project $project, SamplingSite $site) use ($code) {
            $site->samples()->withTrashed()->exists() || $site->indexResults()->exists()
                ? throw ApiException::conflict('This site has samples, so it cannot be deleted. Archive it instead.') : null;
            $code === $site->site_code || throw ValidationException::withMessages(['code' => ['Type the site ID exactly as it is written.']]);

            $files = $site->attachments()->get();
            $paths = $files->flatMap(fn (Attachment $file) => [$file->file_path, $file->thumbnail_path])->filter()->all();
            $files->each->delete();
            $site->depths->each->delete();
            $site->notes->each->delete();
            $site->planPoints()->update(['sampling_site_id' => null]);
            $this->history->add($project, 'site_deleted', "Deleted the site {$site->site_code} {$site->site_name}", $site->only(['site_code', 'site_name', 'latitude', 'longitude']));
            $site->forceDelete();
            DB::afterCommit(fn () => array_map(TenantFiles::delete(...), $paths));
        }, $site);
    }

    /**
     * A change to a site that is not archived.
     *
     * @param  \Closure(SamplingSite): void  $change
     */
    private function change(User $actor, SamplingSite $site, string $ability, \Closure $change): SamplingSite
    {
        return ProjectTransaction::run($actor, $site->project, $ability, function (Project $project, SamplingSite $site) use ($change) {
            self::requireNotArchived($site);
            $change($site);

            return $site;
        }, $site);
    }

    public static function requireNotArchived(SamplingSite $site): void
    {
        $site->site_status !== SiteStatus::Archived || throw ApiException::conflict('This site is archived. Restore it before you change it.');
    }

    /**
     * The environment follows from the type, and fields of another type are not kept.
     *
     * @param  array<string, mixed>|null  $kept  What the site had so far: losing it has to be confirmed first
     */
    private function fitType(SamplingSite $site, ?array $kept = null): void
    {
        $type = $site->site_type;
        $medium = $type->medium() ?? $site->sampling_environment ?? EnvironmentalMedium::Other;
        // Setting an equal value again would not count as a change; a new type changes it.
        $site->sampling_environment = $medium;
        $type === SiteType::Other || $site->type_description = null;
        if ($type === SiteType::Other && ($site->type_description ?? '') === '') {
            throw ValidationException::withMessages(['type_description' => ['Describe the type of this site.']]);
        }
        $details = array_intersect_key($site->details ?? [], $type->fields());
        // MySQL keeps the keys of JSON in its own order, which is no change.
        $saved = $site->exists ? $site->getOriginal('details') : null;
        $site->details = $details === [] ? null : ($details == $saved ? $saved : $details);

        $allowed = [...$type->fields(), ...($type === SiteType::Other ? ['type_description' => []] : [])];
        $lost = array_keys(array_diff_key($kept ?? [], $allowed));
        if ($lost !== []) {
            throw new HttpResponseException(ApiResponse::error('The new type does not have some of the fields that are filled in. They would be removed.', 409, code: 'details_removed', data: ['fields' => $lost]));
        }
    }

    private function nextCode(Project $project): string
    {
        $number = $project->last_site_number;
        do {
            $code = $project->project_code.'-S'.str_pad((string) ++$number, 3, '0', STR_PAD_LEFT);
        } while (SamplingSite::query()->withTrashed()->where('site_code', $code)->exists());

        // Not a change to the project somebody's open form must know about (version, updated_at).
        Project::query()->whereKey($project->getKey())->toBase()->update(['last_site_number' => $number]);
        $project->setAttribute('last_site_number', $number)->syncOriginalAttribute('last_site_number');

        return $code;
    }

    /** @param  list<array<string, mixed>>  $depths */
    private function replaceDepths(SamplingSite $site, array $depths): void
    {
        $errors = SiteRules::depthErrors($depths);
        $errors === [] || throw ValidationException::withMessages($errors);

        $site->depths()->get()->each->delete();
        foreach ($depths as $depth) {
            $site->depths()->save(new SiteDepth([
                'measured_from' => $depth['measured_from'], 'min_depth' => $depth['min_depth'], 'max_depth' => $depth['max_depth'], 'unit' => $depth['unit'],
                'min_depth_m' => SiteRules::metres($depth['min_depth'], $depth['unit']), 'max_depth_m' => SiteRules::metres($depth['max_depth'], $depth['unit']),
            ]));
        }
    }

    /** "0-15 cm ground; 15-30 cm ground": the way a CSV file writes it too. */
    private function describe(SamplingSite $site): string
    {
        return self::depthText($site->depths()->get());
    }

    /** @param  iterable<SiteDepth>  $depths */
    public static function depthText(iterable $depths): string
    {
        return collect($depths)->map(fn (SiteDepth $d) => (float) $d->min_depth.'-'.(float) $d->max_depth." {$d->unit} {$d->measured_from->value}")->implode('; ');
    }
}

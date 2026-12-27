<?php

namespace App\Services\Sites;

use App\Enums\SiteType;
use App\Models\Project;
use App\Models\SamplingSite;
use App\Models\User;
use App\Services\Projects\ProjectHistory;
use App\Services\Projects\ProjectTransaction;
use App\Support\Sites\Coordinate;
use App\Support\Sites\PlaceCheck;
use App\Support\Sites\SiteColumns;
use App\Support\Sites\SiteRules;
use App\Support\Tenancy\TenantContext;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\ValidationException;

/**
 * Sites from a CSV file, or from the browser of an earlier version. The preview and the
 * import do the same, except that the preview saves nothing. Only valid rows are imported,
 * and a row that was imported before is recognised and left out.
 */
class SiteImport
{
    public const MAX = 1000;

    /** What the samples of the browser version were taken from => environment */
    private const BROWSER_TYPES = ['Surface Water' => 'water', 'Groundwater' => 'water', 'Soil' => 'soil', 'Sediment' => 'sediment'];

    public function __construct(private readonly SiteService $sites, private readonly ProjectHistory $history) {}

    /**
     * @param  array<int, array<string, string|null>>  $rows  row number => column => text
     * @param  array<string, string>  $columns  field => column
     */
    public function csv(User $actor, Project $project, array $rows, array $columns, bool $preview): array
    {
        $entries = [];
        foreach ($rows as $number => $row) {
            [$values, $errors] = SiteColumns::values(array_map(fn (string $column) => $row[$column] ?? null, $columns));
            $entries[] = ['row' => $number, 'id' => null, 'values' => $values, 'errors' => $errors, 'key' => fn (array $v) => ['csv', $v['site_name'], $v['latitude'], $v['longitude'], $v['field_code'] ?? '']];
        }

        return $this->run($actor, $project, $entries, $preview, 'a CSV file');
    }

    /** @param  list<mixed>  $rows  Sites as the browser kept them */
    public function browser(User $actor, Project $project, array $rows, bool $preview): array
    {
        $entries = [];
        foreach ($rows as $index => $row) {
            $row = is_array($row) ? $row : [];
            $id = is_scalar($row['id'] ?? null) ? mb_substr((string) $row['id'], 0, 200) : '';
            $type = is_string($row['sampleType'] ?? null) && $row['sampleType'] !== '' ? $row['sampleType'] : 'Unknown';
            $entries[] = ['row' => $index + 1, 'id' => $id, 'errors' => $id === '' ? ['This record is damaged and cannot be read.'] : [], 'values' => [
                'site_name' => $row['name'] ?? null, 'latitude' => $row['lat'] ?? null, 'longitude' => $row['lng'] ?? null, 'elevation' => ($row['elevation'] ?? '') === '' ? null : $row['elevation'], 'description' => ($row['description'] ?? '') === '' ? null : $row['description'],
                'site_type' => SiteType::Other->value, 'type_description' => $type, 'sampling_environment' => self::BROWSER_TYPES[$type] ?? 'other',
            ], 'key' => fn (array $v) => ['browser', $actor->getKey(), $id, $v['site_name']]];
        }

        return $this->run($actor, $project, $entries, $preview, 'the browser');
    }

    /** @param  list<array{row: int, id: string|null, values: array<string, mixed>, errors: list<string>, key: \Closure}>  $entries */
    private function run(User $actor, Project $project, array $entries, bool $preview, string $from): array
    {
        return ProjectTransaction::run($actor, $project, 'create', function (Project $project) use ($actor, $entries, $preview, $from) {
            $places = new PlaceCheck($project);
            $country = $project->studyArea()->value('country') ?? TenantContext::current()->organization()->country;
            $known = $project->samplingSites()->withTrashed()->whereNotNull('import_key')->get(['id', 'organization_id', 'project_id', 'site_code', 'site_name', 'import_key'])->keyBy('import_key');
            $seen = [];
            $results = [];

            foreach ($entries as $entry) {
                [$values, $errors] = $this->check($entry['values']);
                $errors = [...$entry['errors'], ...$errors];
                $key = $errors === [] ? hash('sha256', (string) json_encode($entry['key']($values))) : null;
                if ($key !== null && isset($seen[$key])) {
                    $errors = ["This is the same site as in row {$seen[$key]}."];
                }
                $site = $errors === [] ? $known->get($key) : null;
                $result = match (true) {
                    $errors !== [] => 'invalid', $site !== null => 'exists', $preview => 'ready', default => 'imported',
                };
                $warnings = [];
                if (in_array($result, ['ready', 'imported'], true)) {
                    $warnings = array_column($places->warnings($values['latitude'], $values['longitude']), 'message');
                    $columns = SiteRules::columns([...$values, 'country' => $values['country'] ?? $country, 'coordinate_source' => 'imported']);
                    $site = $preview ? (new SamplingSite)->fill($columns) : $this->sites->add($actor, $project, $columns, $values['depths'] ?? [], 'site_imported', "Imported from {$from}:", $key);
                    $places->add($site);
                }
                $key === null || $seen[$key] ??= $entry['row'];
                $results[] = [
                    'row' => $entry['row'], 'id' => $entry['id'], 'result' => $result, 'errors' => $errors, 'warnings' => $warnings,
                    'name' => is_scalar($entry['values']['site_name'] ?? null) ? mb_substr((string) $entry['values']['site_name'], 0, 255) : null,
                    'latitude' => $errors === [] ? (float) $values['latitude'] : null, 'longitude' => $errors === [] ? (float) $values['longitude'] : null,
                    'site' => $site?->exists ? $site->only(['id', 'site_code', 'site_name']) : null,
                ];
            }
            $counts = [...['ready' => 0, 'imported' => 0, 'exists' => 0, 'invalid' => 0], ...array_count_values(array_column($results, 'result'))];
            $counts['imported'] > 0 && $this->history->add($project, 'sites_imported', "Imported {$counts['imported']} sampling sites from {$from}", null, array_filter(['imported' => $counts['imported'], 'already_there' => $counts['exists'], 'not_valid' => $counts['invalid']]));

            return ['rows' => $results, 'counts' => $counts];
        }, (new SamplingSite)->fill(['project_id' => $project->getKey()]));
    }

    /** @param  array<string, mixed>  $values  @return array{array<string, mixed>, list<string>} */
    private function check(array $values): array
    {
        $type = is_string($values['site_type'] ?? null) ? SiteType::tryFrom($values['site_type']) : null;
        $check = Validator::make(SiteRules::prepare($values), SiteRules::all($type), SiteRules::messages(), SiteRules::attributes());
        if ($check->fails()) {
            return [[], $check->errors()->all()];
        }
        $values = $check->validated();
        $values['latitude'] = Coordinate::format((float) $values['latitude']);
        $values['longitude'] = Coordinate::format((float) $values['longitude']);

        return [$values, array_merge(...array_values(SiteRules::depthErrors($values['depths'] ?? [])))];
    }

    /** @param  array<string, string>  $columns  field => column  @param  list<string>  $header */
    public static function requireColumns(array $columns, array $header): void
    {
        $unknown = [...array_diff(array_keys($columns), array_keys(SiteColumns::FIELDS)), ...array_diff($columns, $header)];
        $unknown === [] || throw ValidationException::withMessages(['columns' => ['This column does not exist: '.implode(', ', $unknown).'.']]);
        $missing = array_diff(SiteColumns::REQUIRED, array_keys($columns));
        $missing === [] || throw ValidationException::withMessages(['columns' => ['Choose a column for: '.implode(', ', $missing).'.']]);
    }
}

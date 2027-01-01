<?php

namespace App\Support\Tenancy;

use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use RuntimeException;

/**
 * Finds records without an organization and records linked across organizations or
 * projects. It reads the schema, so new tables are covered without a change here.
 * Read only: it reports and never repairs.
 *
 * Works on plain tables on purpose: the migrations of STEP 08 use it too.
 */
final class TenancyCheck
{
    /** Tables where organization_id may be empty, and what an empty value means. */
    public const NULLABLE = [
        'standards' => 'shared', 'standard_limits' => 'shared', 'pollution_indices' => 'shared', 'analytical_methods' => 'shared', 'method_analytes' => 'shared', 'map_layers' => 'shared', 'map_layer_versions' => 'shared',
        'heavy_metals' => 'shared', 'metal_values' => 'shared', 'metal_versions' => 'shared',
        'activity_logs' => 'platform', 'user_invitations' => 'platform', 'notifications' => 'personal',
        // The organization last worked in; membership is organization_members.
        'users' => 'preference',
    ];

    /** Code column => [parent key, parent table], for tables that got their organization in STEP 08. */
    private const CODES = [
        'sampling_sites' => ['site_code', 'project_id', 'projects'],
        'samples' => ['sample_code', 'project_id', 'projects'],
        'reports' => ['report_code', 'project_id', 'projects'],
        'datasets' => ['dataset_code', 'project_id', 'projects'],
        'analyses' => ['analysis_code', 'project_id', 'projects'],
        'instruments' => ['instrument_code', 'laboratory_id', 'laboratories'],
    ];

    /** @return list<string> Everything that is wrong, in words. Empty: all good. */
    public static function all(): array
    {
        return [...self::missing(), ...self::mismatches(), ...self::projectMismatches(), ...self::people(), ...self::duplicateCodes()];
    }

    /** @param  list<string>  $problems */
    public static function stopOn(array $problems, string $message): void
    {
        if ($problems !== []) {
            throw new RuntimeException($message.":\n- ".implode("\n- ", $problems));
        }
    }

    /** @return Collection<int, string> Tables with organization_id. */
    public static function tables(): Collection
    {
        return collect(Schema::getTables(Schema::getCurrentSchemaName()))->pluck('name')
            ->filter(fn (string $table) => Schema::hasColumn($table, 'organization_id'))->values();
    }

    /** @return list<string> */
    public static function missing(): array
    {
        return self::tables()->reject(fn (string $table) => isset(self::NULLABLE[$table]))
            ->map(fn (string $table) => self::describe(DB::table($table)->whereNull('organization_id'), $table, 'without an organization'))
            ->filter()->values()->all();
    }

    /** Children whose parent belongs to another organization. @return list<string> */
    public static function mismatches(): array
    {
        $problems = [];

        foreach (self::links('organization_id', ['users', 'organizations']) as [$table, $parent, $columns]) {
            $rows = self::join($table, $parent, $columns)
                ->whereNotNull('parent_row.organization_id')
                ->where(fn ($q) => $q->whereColumn("{$table}.organization_id", '!=', 'parent_row.organization_id')->orWhereNull("{$table}.organization_id"));
            $problems[] = self::describe($rows, $table, 'linked to '.str_replace('_', ' ', $parent).' of another organization');
        }

        return array_values(array_filter($problems));
    }

    /** Records of one project linked to a record of another project. @return list<string> */
    public static function projectMismatches(): array
    {
        $problems = [];

        foreach (self::links('project_id', ['projects']) as [$table, $parent, $columns]) {
            $rows = self::join($table, $parent, $columns)->whereColumn("{$table}.project_id", '!=', 'parent_row.project_id');
            $problems[] = self::describe($rows, $table, 'linked to '.str_replace('_', ' ', $parent).' of another project');
        }

        return array_values(array_filter($problems));
    }

    /** People in a project who are not in its organization. @return list<string> */
    public static function people(): array
    {
        $rows = DB::table('project_user')->whereNotExists(fn ($q) => $q->from('organization_members')
            ->whereColumn('organization_members.organization_id', 'project_user.organization_id')
            ->whereColumn('organization_members.user_id', 'project_user.user_id'));

        return array_values(array_filter([self::describe($rows, 'project_user', 'for people who are not members of the organization')]));
    }

    /** @return list<string> */
    public static function duplicateCodes(): array
    {
        $problems = [];

        foreach (self::CODES as $table => [$code, $key, $parent]) {
            $rows = DB::table($table)->join($parent, "{$parent}.id", '=', "{$table}.{$key}")
                ->groupBy("{$parent}.organization_id", "{$table}.{$code}")->havingRaw('count(*) > 1')
                ->get(["{$parent}.organization_id", "{$table}.{$code} as code", DB::raw('count(*) as total')]);

            foreach ($rows as $row) {
                $problems[] = "{$table}: the code {$row->code} is used {$row->total} times in organization {$row->organization_id}";
            }
        }

        return $problems;
    }

    /**
     * Foreign keys between two tables that both have $column.
     *
     * @param  list<string>  $except  Parents to skip.
     * @return list<array{string, string, array<string, string>}>
     */
    private static function links(string $column, array $except): array
    {
        $links = [];

        foreach (Schema::getTables(Schema::getCurrentSchemaName()) as ['name' => $table]) {
            if ($table === 'users' || ! Schema::hasColumn($table, $column)) {
                continue;
            }
            foreach (Schema::getForeignKeys($table) as $key) {
                $parent = $key['foreign_table'];
                // A key that contains organization_id cannot be wrong: the database enforces it.
                if (in_array($parent, $except, true) || in_array('organization_id', $key['columns'], true) || ! Schema::hasColumn($parent, $column)) {
                    continue;
                }
                $links[] = [$table, $parent, array_combine($key['columns'], $key['foreign_columns'])];
            }
        }

        return $links;
    }

    /** @param  array<string, string>  $columns */
    private static function join(string $table, string $parent, array $columns): \Illuminate\Database\Query\Builder
    {
        return DB::table($table)->join("{$parent} as parent_row", function ($join) use ($table, $columns) {
            foreach ($columns as $child => $own) {
                $join->on("{$table}.{$child}", '=', "parent_row.{$own}");
            }
        });
    }

    private static function describe(\Illuminate\Database\Query\Builder $rows, string $table, string $problem): ?string
    {
        $count = (clone $rows)->count();

        if ($count === 0) {
            return null;
        }

        $ids = $rows->orderBy("{$table}.id")->limit(10)->pluck("{$table}.id")->implode(', ');

        return "{$table}: {$count} ".($count === 1 ? 'record' : 'records')." {$problem} (ID {$ids}".($count > 10 ? ', ...' : '').')';
    }
}

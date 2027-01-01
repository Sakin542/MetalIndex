<?php

namespace App\Support\Custody;

/**
 * The text of one custody event and its fingerprint: "metalindex-custody/1", then a JSON array
 * with the fields below in this order. The fingerprint of the entry before it is one of them,
 * so a change to an old entry shows in every entry after it. CUSTODY.md describes the format.
 *
 * Never change FIELDS or how a value is written: make a second format instead.
 */
final class CustodyChain
{
    public const FORMAT = 'metalindex-custody/1';

    /** column => decimals of a number, "bool", or null for the value as it is */
    private const FIELDS = [
        'sequence' => 0, 'previous_fingerprint' => null, 'organization_id' => 0, 'project_id' => 0, 'sample_id' => 0, 'sample_container_id' => 0, 'type' => null, 'user_id' => 0, 'occurred_at' => null, 'device_at' => null, 'created_at' => null,
        'previous_holder_id' => 0, 'from_storage_place_id' => 0, 'from_outside' => null, 'to_user_id' => 0, 'storage_place_id' => 0, 'outside_holder' => null, 'laboratory_id' => 0, 'sample_transfer_id' => 0, 'location' => null,
        'latitude' => 7, 'longitude' => 7, 'gps_accuracy' => 2, 'condition' => null, 'temperature' => 2, 'seal_number' => null, 'note' => null, 'photo_sha256' => null, 'corrects_id' => 0, 'did_not_happen' => 'bool', 'is_late' => 'bool', 'source' => null,
    ];

    /** @param  array<string, mixed>  $row  The columns as the database has them */
    public static function text(array $row): string
    {
        $values = [];
        foreach (self::FIELDS as $column => $kind) {
            $value = $row[$column] ?? null;
            $values[] = match (true) {
                $value === null => $kind === 'bool' ? false : null,
                $kind === 'bool' => (bool) $value,
                $kind === 0 => (int) $value,
                $kind !== null => number_format((float) $value, $kind, '.', ''),
                default => (string) $value,
            };
        }

        return self::FORMAT."\n".json_encode($values, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR);
    }

    /** The same columns, with numbers as the database writes them. @param  array<string, mixed>  $row  @return array<string, mixed> */
    public static function exact(array $row): array
    {
        foreach (self::FIELDS as $column => $decimals) {
            is_int($decimals) && $decimals > 0 && isset($row[$column]) && $row[$column] = number_format((float) $row[$column], $decimals, '.', '');
        }

        return $row;
    }

    /** @param  array<string, mixed>  $row */
    public static function fingerprint(array $row): string
    {
        return hash('sha256', self::text($row));
    }

    /**
     * The first entry that is not what was written down, or NULL when all of them are.
     *
     * @param  iterable<array<string, mixed>>  $rows  All entries of one container, by sequence
     * @param  int  $count  How many the container says it has
     * @param  ?string  $newest  The fingerprint the container says the last one has
     * @return array{event_id: ?int, sequence: int, why: string}|null
     */
    public static function firstMismatch(iterable $rows, int $count, ?string $newest): ?array
    {
        $previous = null;
        $expected = 0;
        foreach ($rows as $row) {
            $expected++;
            $why = match (true) {
                (int) $row['sequence'] !== $expected => 'An entry before this one is missing.',
                $row['previous_fingerprint'] !== $previous => 'It does not follow from the entry before it.',
                ! hash_equals(self::fingerprint($row), (string) $row['fingerprint']) => 'Its content was changed after it was written down.',
                default => null,
            };
            if ($why !== null) {
                return ['event_id' => (int) $row['id'], 'sequence' => $expected, 'why' => $why];
            }
            $previous = $row['fingerprint'];
        }

        return $expected === $count && $previous === $newest ? null : ['event_id' => null, 'sequence' => $expected + 1, 'why' => 'Entries at the end are missing or were added outside the application.'];
    }
}

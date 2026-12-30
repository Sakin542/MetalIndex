<?php

namespace App\Support\Field;

use App\Enums\SiteStatus;
use App\Models\Attachment;
use App\Models\FieldNote;
use App\Models\FieldVisitSite;
use App\Models\Sample;
use App\Models\SampleContainer;
use App\Models\SamplingSite;
use App\Models\SamplingVisit;
use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Model;

/**
 * The field record of a visit as text that is signed: "metalindex-field-record/1", then one
 * JSON array for each thing, in a fixed order. lib/field/record.js of the frontend writes
 * exactly the same text, and FIELD.md in the root of the repository describes it.
 */
final class FieldText
{
    public const FORMAT = 'metalindex-field-record/1';

    /** What a phone calls a record: its own UUID, or the ID of the server for what the phone did not make. */
    public static function ref(?Model $record): ?string
    {
        return $record === null ? null : ($record->getAttributes()['field_uuid'] ?? "#{$record->getKey()}");
    }

    /** With plan, team, siteProgress.site, samples.containers, samples.readings, samples.samplingSite, samples.original, fieldNotes and fieldPhotos */
    public static function of(SamplingVisit $visit): string
    {
        $sites = $visit->siteProgress->mapWithKeys(fn (FieldVisitSite $p) => [$p->sampling_site_id => $p->site]);
        $samples = $visit->samples->keyBy('id');
        $sites = $sites->union($samples->mapWithKeys(fn (Sample $s) => [$s->sampling_site_id => $s->samplingSite]));
        $notes = $visit->fieldNotes->where('kind', 'note');
        $about = fn (?int $site, ?int $sample) => match (true) {
            $sample !== null => 'sample '.self::ref($samples[$sample] ?? Sample::query()->withTrashed()->find($sample)),
            $site !== null => 'site '.self::ref($sites[$site] ?? SamplingSite::query()->withTrashed()->find($site)), default => 'visit',
        };

        $rows = [
            ['visit', $visit->id, $visit->field_revision, $visit->start_date->toDateString(), $visit->end_date->toDateString(), $visit->started_at, $visit->finished_at, self::json($visit->field_reasons ?? [])],
            ['team', ...$visit->team->pluck('user_id')->sort()->values()->all()],
            ...self::sorted($sites->filter(fn (?SamplingSite $s) => $s?->proposed_in_visit_id === $visit->id)->map(fn (SamplingSite $s) => ['proposed_site', self::ref($s), $s->site_name, $s->site_type->value, self::number($s->latitude, 7), self::number($s->longitude, 7), self::number($s->coordinate_accuracy, 2), $s->proposal_reason])),
            // The phone does not get archived sites.
            ...self::sorted($visit->siteProgress->reject(fn (FieldVisitSite $p) => $p->site->site_status === SiteStatus::Archived)->map(fn (FieldVisitSite $p) => ['site', self::ref($p->site), $p->status->value, $p->reason])),
            ...self::sorted($samples->map(fn (Sample $s) => self::sample($s))),
            ...self::sorted($samples->flatMap(fn (Sample $s) => $s->containers->map(fn (SampleContainer $c) => self::container($s, $c)))),
            ...self::sorted($samples->flatMap(fn (Sample $s) => $s->readings->map(fn ($r) => ['reading', self::ref($s), $r->parameter->value, self::number($r->value, 4), $r->unit, $r->instrument, $r->measured_at]))),
            ...self::sorted($notes->map(fn (FieldNote $n) => ['note', $n->uuid, $about($n->sampling_site_id, $n->sample_id), $n->user_id, $n->written_at, $n->mark, self::json($n->choices ?? []), $n->body])),
            ...self::sorted($visit->fieldPhotos->map(fn (Attachment $p) => ['photo', $p->field_uuid, $about($p->attachable_type === 'sampling_site' ? $p->attachable_id : null, $p->attachable_type === 'sample' ? $p->attachable_id : null),
                $p->field_category->value, $p->photo_source, $p->captured_at, self::number($p->latitude, 7), self::number($p->longitude, 7), self::number($p->gps_accuracy, 2), $p->description, $p->original_sha256])),
        ];

        return implode("\n", [self::FORMAT, ...array_map(self::line(...), $rows)]);
    }

    public static function fingerprint(string $record): string
    {
        return hash('sha256', $record);
    }

    /** @return list<mixed> */
    private static function sample(Sample $s): array
    {
        $state = match (true) {
            $s->isPlanned() => 'planned', $s->status->value === 'cancelled' => 'cancelled', default => 'collected',
        };

        return [
            'sample', self::ref($s), $state, self::ref($s->samplingSite), $s->sample_type->value, $s->qc_kind->value, self::ref($s->original), $s->field_code, $s->unplanned_reason,
            $s->collection_date?->toDateString(), $s->collection_time === null ? null : substr($s->collection_time, 0, 5), $s->collected_timezone, $s->time_unknown_reason, $s->collected_by, self::json(collect($s->team_member_ids ?? [])->sort()->values()->all()),
            self::number($s->sample_depth, 3), self::number($s->depth_bottom, 3), $s->depth_unit, $s->depth_reference?->value,
            self::number($s->latitude, 7), self::number($s->longitude, 7), self::number($s->gps_accuracy, 2), self::number($s->gps_altitude, 2), $s->gps_source, $s->gps_captured_at,
            $s->collection_kind, $s->composite_count, self::json($s->composite_parts ?? []), $s->is_filtered, $s->filtered_where, self::number($s->filter_pore_um, 3),
            $s->collection_method, $s->weather, $s->sample_description, self::json($s->type_details ?? []), self::json($s->field_reasons ?? []),
        ];
    }

    /** @return list<mixed> */
    private static function container(Sample $s, SampleContainer $c): array
    {
        return [
            'container', self::ref($s), self::ref($c), $c->type, self::number($c->amount, 3), $c->unit, $c->purpose, $c->condition, $c->storage_place, $c->preservation_method, $c->preservation_chemical,
            $c->preservation_amount, self::number($c->preservation_ph, 2), self::number($c->storage_temperature, 2), $c->preserved_at, $c->preserved_by, $c->exception_reason,
        ];
    }

    /** Every value is text or null, so that both sides write it the same way. @param  list<mixed>  $row */
    private static function line(array $row): string
    {
        return self::encode(array_map(fn (mixed $value) => match (true) {
            $value === null => null, $value instanceof CarbonInterface => $value->copy()->utc()->format('Y-m-d\TH:i:s\Z'), is_bool($value) => $value ? 'yes' : 'no', default => self::clean((string) $value),
        }, $row));
    }

    /** By the text of the line; both sides compare the bytes. @param  iterable<list<mixed>>  $rows  @return list<list<mixed>> */
    private static function sorted(iterable $rows): array
    {
        $rows = [...collect($rows)->values()];
        usort($rows, fn (array $a, array $b) => strcmp(implode('|', array_map(strval(...), array_slice($a, 1, 2))), implode('|', array_map(strval(...), array_slice($b, 1, 2)))));

        return $rows;
    }

    /** With sorted keys and only text inside; nothing when it is empty. @param  array<mixed>  $value */
    private static function json(array $value): ?string
    {
        if ($value === []) {
            return null;
        }
        $plain = function (mixed $v) use (&$plain): mixed {
            if (is_array($v)) {
                array_is_list($v) || ksort($v, SORT_STRING);

                return array_map($plain, $v);
            }

            return is_bool($v) ? ($v ? 'yes' : 'no') : self::clean(preg_match('/^-?\d+(\.\d+)?$/D', (string) $v) === 1 ? self::number($v, 6) : (string) $v);
        };

        return self::encode($plain($value));
    }

    /** "12.5", never "12.500" or "-0". */
    public static function number(mixed $value, int $decimals): ?string
    {
        if ($value === null || $value === '') {
            return null;
        }
        $text = number_format((float) $value, $decimals, '.', '');
        $text = str_contains($text, '.') ? rtrim(rtrim($text, '0'), '.') : $text;

        return $text === '-0' ? '0' : $text;
    }

    /** Without control characters and marks that turn the direction of text around. */
    public static function clean(?string $text): ?string
    {
        if ($text === null) {
            return null;
        }
        $text = preg_replace('/[\x{0000}-\x{0008}\x{000B}\x{000C}\x{000E}-\x{001F}\x{007F}\x{202A}-\x{202E}\x{2066}-\x{2069}\x{FEFF}]/u', '', str_replace(["\r\n", "\r"], "\n", $text)) ?? '';
        $text = preg_replace('/^[ \t\n]+|[ \t\n]+$/D', '', $text);

        return $text === '' ? null : $text;
    }

    private static function encode(array $value): string
    {
        return json_encode($value, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_LINE_TERMINATORS | JSON_THROW_ON_ERROR);
    }
}

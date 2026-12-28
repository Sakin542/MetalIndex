<?php

namespace App\Services\Sampling;

use App\Enums\PlanPointStatus;
use App\Enums\PointOrigin;
use App\Enums\SamplingMethod;
use App\Enums\VisitStatus;
use App\Models\SamplingPlan;
use App\Models\SamplingPlanPoint;
use App\Models\SamplingVisit;
use App\Support\Csv;
use Illuminate\Support\Collection;
use Symfony\Component\HttpFoundation\StreamedResponse;

/** The points and visits of a plan as files, and the method in words. Only values saved with the plan are used. */
class PlanFiles
{
    private const COLUMNS = ['label', 'latitude', 'longitude', 'status', 'stratum', 'origin', 'reason', 'decision_reason', 'original_latitude', 'original_longitude', 'background', 'site_code'];

    public function __construct(private readonly PlanMap $map) {}

    /** Rejected points too, with their status and reason. */
    public function csv(SamplingPlan $plan): StreamedResponse
    {
        return Csv::download($this->name($plan, 'csv'), self::COLUMNS, $this->points($plan)->map(fn (SamplingPlanPoint $p) => array_values($this->row($p))));
    }

    public function geojson(SamplingPlan $plan): StreamedResponse
    {
        $features = $this->points($plan)->map(fn (SamplingPlanPoint $p) => [
            // GeoJSON wants the longitude first.
            'type' => 'Feature', 'geometry' => ['type' => 'Point', 'coordinates' => [(float) $p->longitude, (float) $p->latitude]], 'properties' => array_diff_key($this->row($p), ['latitude' => 0, 'longitude' => 0]),
        ])->all();

        return $this->send($this->name($plan, 'geojson'), 'application/geo+json', json_encode(['type' => 'FeatureCollection', 'features' => $features], JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR));
    }

    /** For a GPS device: only the places to go to. */
    public function gpx(SamplingPlan $plan): StreamedResponse
    {
        $text = fn (?string $value) => htmlspecialchars((string) preg_replace('/[\x00-\x08\x0B\x0C\x0E-\x1F]/', '', (string) $value), ENT_XML1 | ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
        $points = $this->points($plan)->whereIn('status', PlanPointStatus::used())
            ->map(fn (SamplingPlanPoint $p) => "  <wpt lat=\"{$p->latitude}\" lon=\"{$p->longitude}\">\n    <name>{$text($p->label)}</name>\n    <desc>{$text(implode('. ', array_filter([$p->stratum, $p->reason, $p->decision_reason])))}</desc>\n  </wpt>\n")->implode('');

        return $this->send($this->name($plan, 'gpx'), 'application/gpx+xml', "<?xml version=\"1.0\" encoding=\"UTF-8\"?>\n<gpx version=\"1.1\" creator=\"MetalIndex\" xmlns=\"http://www.topografix.com/GPX/1/1\">\n  <metadata>\n    <name>{$text($plan->name)}</name>\n  </metadata>\n{$points}</gpx>\n");
    }

    /** iCalendar (RFC 5545). Whole days, so no time zone can shift them. @param  bool  $internal  With the notes of the team */
    public function calendar(SamplingPlan $plan, bool $internal): StreamedResponse
    {
        $lines = ['BEGIN:VCALENDAR', 'VERSION:2.0', 'PRODID:-//MetalIndex//Sampling plan//EN', 'CALSCALE:GREGORIAN', 'METHOD:PUBLISH', 'X-WR-CALNAME:'.self::escape($plan->name)];
        foreach ($this->visits($plan) as $visit) {
            $about = array_filter([
                "Status: {$visit->status->label()}", $this->describePoints($plan, $visit),
                $visit->team->isEmpty() ? null : 'Team: '.$visit->team->map(fn ($m) => $m->user->name.($m->is_leader ? ' (leader)' : ''))->implode(', '),
                $visit->equipment === null ? null : 'Equipment: '.implode(', ', $visit->equipment), $internal ? $visit->notes : null,
            ]);
            array_push($lines, 'BEGIN:VEVENT', "UID:sampling-visit-{$visit->id}@metalindex", 'DTSTAMP:'.$visit->updated_at->utc()->format('Ymd\THis\Z'), "SEQUENCE:{$visit->version}",
                'DTSTART;VALUE=DATE:'.$visit->start_date->format('Ymd'),
                'DTEND;VALUE=DATE:'.$visit->end_date->copy()->addDay()->format('Ymd'), // the first day after the visit
                'SUMMARY:'.self::escape("Sampling: {$plan->name}"), 'DESCRIPTION:'.self::escape(implode("\n", $about)),
                'STATUS:'.($visit->status === VisitStatus::Cancelled ? 'CANCELLED' : 'CONFIRMED'), 'END:VEVENT');
        }
        $lines[] = 'END:VCALENDAR';

        return $this->send($this->name($plan, 'ics'), 'text/calendar; charset=utf-8', implode('', array_map(fn (string $line) => self::fold($line)."\r\n", $lines)));
    }

    /** For the methods section of a paper. */
    public function method(SamplingPlan $plan): string
    {
        $plan->loadMissing(['strata', 'exclusions', 'pointsRun']);
        $run = $plan->method === SamplingMethod::Manual ? null : $plan->pointsRun;
        $input = $run?->input;
        $settings = $input['settings'] ?? [];
        $all = $this->points($plan);
        $used = $all->whereIn('status', PlanPointStatus::used());
        $density = $this->map->density($plan, $all);
        $number = fn (?float $value, int $digits = 2) => $value === null ? 'not known' : number_format($value, $digits);
        $text = ["{$plan->name}, version {$plan->version_number} (".strtolower($plan->status->label()).')', ''];

        $text[] = "Sampling of {$this->medium($plan)} was planned with {$plan->method->sentence()}. The plan has {$used->count()} sampling points".($plan->status->value === 'draft' ? ' (draft, not approved)' : '').'.';
        if ($density['area'] !== null) {
            $text[] = "The area covers {$number($density['area']['total_km2'])} km²".($density['area']['excluded_km2'] > 0 ? "; {$number($density['area']['excluded_km2'])} km² were excluded, which leaves {$number($density['area']['usable_km2'])} km²" : '').'.';
        }
        $density['line_km'] !== null && $text[] = "The line is {$number($density['line_km'])} km long.";
        $plan->exclusions->isEmpty() || $text[] = 'Excluded zones: '.$plan->exclusions->map(fn ($zone) => "{$zone->name} (".strtolower($zone->reason->label()).')')->implode(', ').'.';

        $text[] = match ($plan->method) {
            SamplingMethod::Grid => "Points were placed on a {$settings['pattern']} grid with a spacing of {$number($run->summary['spacing'] ?? null, 1)} m, turned by {$number((float) $settings['rotation'], 1)} degrees, with a ".($settings['start'] === 'fixed' ? 'fixed start at '.$settings['start_point'][1].', '.$settings['start_point'][0].' (latitude, longitude)' : 'random start').'.',
            SamplingMethod::Random => 'Points were drawn at random with an equal chance for every part of the area'.(($settings['min_distance'] ?? 0) > 0 ? " and at least {$number($settings['min_distance'], 0)} m apart" : '').'.',
            SamplingMethod::Stratified => 'Points were shared between the strata '.['equal' => 'equally', 'area' => 'in proportion to their area', 'custom' => 'by the weights given'][$settings['share']].(($settings['minimum'] ?? 0) > 0 ? ", with at least {$settings['minimum']} per stratum" : '').', and placed '.($settings['placement'] === 'grid' ? "on a {$settings['pattern']} grid" : 'at random'.(($settings['min_distance'] ?? 0) > 0 ? ", at least {$number($settings['min_distance'], 0)} m apart," : '')).' in each stratum.',
            SamplingMethod::Line => "Points were placed every {$number($run->summary['spacing'] ?? null, 1)} m along the line".(($settings['offset'] ?? 0) > 0 && $settings['by'] === 'spacing' ? ", starting at {$number($settings['offset'], 0)} m" : '').'.',
            SamplingMethod::Manual => 'Every point was chosen by the researchers.',
        };
        foreach ($density['strata'] as $stratum) {
            $text[] = "- {$stratum['name']}: {$number($stratum['area_km2'])} km², {$stratum['points']} points, {$number($stratum['per_km2'])} points per km²";
        }
        $density['per_km2'] !== null && $text[] = "The density is {$number($density['per_km2'])} points per km² ({$number($density['km2_per_point'])} km² per point).";
        $density['per_km'] !== null && $text[] = "The density is {$number($density['per_km'])} points per km.";
        $density['nearest'] !== null && $text[] = "The distance to the nearest point is {$number($density['nearest']['average_m'], 0)} m on average (minimum {$number($density['nearest']['min_m'], 0)} m, maximum {$number($density['nearest']['max_m'], 0)} m).";
        $plan->target_density === null || $text[] = "The target density was {$number($plan->target_density)} points per ".($plan->method === SamplingMethod::Line ? 'km' : 'km²')." ({$plan->target_density_source}).";
        if ($run !== null) {
            $text[] = 'Points can be generated again with '.(isset($settings['seed']) ? "random seed {$settings['seed']} and " : '')."algorithm version {$run->algorithm_version}. Distances and areas were calculated in the {$run->summary['projection']['name']} projection centred on the area.";
        }
        $plan->assumptions === null || $text[] = "Assumptions: {$plan->assumptions}";

        $changed = $all->filter(fn (SamplingPlanPoint $p) => $p->status === PlanPointStatus::Rejected || $p->status === PlanPointStatus::Replaced || $p->moved() || $p->origin !== PointOrigin::Generated);
        if ($changed->isNotEmpty() && $plan->method !== SamplingMethod::Manual) {
            $text = [...$text, '', "Points that differ from the generated ones ({$changed->count()}):", ...$changed->map(fn (SamplingPlanPoint $p) => "- {$p->label}: ".match (true) {
                $p->status === PlanPointStatus::Rejected => "rejected. {$p->decision_reason}",
                $p->status === PlanPointStatus::Replaced => "replaced. {$p->decision_reason}",
                $p->moved() => "moved from {$p->original_latitude}, {$p->original_longitude} to {$p->latitude}, {$p->longitude}. {$p->decision_reason}",
                default => "added. {$p->reason}",
            })];
        }

        return implode("\n", $text)."\n";
    }

    public function methodFile(SamplingPlan $plan): StreamedResponse
    {
        return $this->send($this->name($plan, 'txt'), 'text/plain; charset=utf-8', $this->method($plan));
    }

    /** "All 24 points" or their labels. */
    private function describePoints(SamplingPlan $plan, SamplingVisit $visit): string
    {
        $used = $this->points($plan)->whereIn('status', PlanPointStatus::used());

        return $visit->point_ids === null ? "All {$used->count()} points" : 'Points: '.$used->whereIn('id', $visit->point_ids)->pluck('label')->implode(', ');
    }

    /** @return Collection<int, SamplingPlanPoint> */
    private function points(SamplingPlan $plan): Collection
    {
        return $plan->relationLoaded('points') ? $plan->points : $plan->setRelation('points', $plan->points()->with('samplingSite:id,organization_id,site_code')->orderBy('id')->get())->points;
    }

    /** @return Collection<int, SamplingVisit> */
    private function visits(SamplingPlan $plan): Collection
    {
        return $plan->visits()->with('team.user:id,name')->orderBy('start_date')->orderBy('id')->get();
    }

    /** @return array<string, mixed> */
    private function row(SamplingPlanPoint $p): array
    {
        return array_combine(self::COLUMNS, [
            $p->label, $p->latitude, $p->longitude, $p->status->value, $p->stratum, $p->origin->value, $p->reason, $p->decision_reason,
            $p->moved() ? $p->original_latitude : null, $p->moved() ? $p->original_longitude : null, $p->is_background ? 'yes' : 'no', $p->samplingSite?->site_code,
        ]);
    }

    private function medium(SamplingPlan $plan): string
    {
        return $plan->sample_environment->value === 'other' ? 'the environment' : strtolower($plan->sample_environment->label());
    }

    private function name(SamplingPlan $plan, string $extension): string
    {
        return (trim((string) preg_replace('/[^a-z0-9]+/', '-', strtolower($plan->name)), '-') ?: 'sampling-plan')."-v{$plan->version_number}.{$extension}";
    }

    private function send(string $name, string $type, string $content): StreamedResponse
    {
        return response()->streamDownload(function () use ($content) {
            echo $content;
        }, $name, ['Content-Type' => $type]);
    }

    private static function escape(string $text): string
    {
        return str_replace(['\\', ';', ',', "\r\n", "\n", "\r"], ['\\\\', '\;', '\,', '\n', '\n', '\n'], $text);
    }

    /** Lines of 75 bytes at most, never inside a character. */
    private static function fold(string $line): string
    {
        $folded = '';
        while (strlen($line) > 73) {
            $part = mb_strcut($line, 0, 73, 'UTF-8');
            $folded .= "{$part}\r\n ";
            $line = substr($line, strlen($part));
        }

        return $folded.$line;
    }
}

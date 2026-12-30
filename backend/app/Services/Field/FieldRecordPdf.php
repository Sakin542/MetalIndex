<?php

namespace App\Services\Field;

use App\Enums\FieldPhotoCategory;
use App\Enums\FieldSiteStatus;
use App\Jobs\MakeFieldRecord;
use App\Models\Attachment;
use App\Models\FieldSignature;
use App\Models\SamplingVisit;
use App\Models\User;
use App\Services\Access\ActivityLogger;
use App\Services\Organizations\OrganizationSettingsService;
use App\Services\Spatial\Worker;
use App\Support\Field\FieldText;
use App\Support\Tenancy\TenantContext;
use App\Support\Tenancy\TenantFiles;
use Illuminate\Support\Carbon;
use Throwable;

/** The printable field record of a visit: everything on it, with small pictures and the signatures. */
class FieldRecordPdf
{
    public function __construct(private readonly FieldRows $rows, private readonly FieldLive $live, private readonly Worker $worker, private readonly ActivityLogger $activity, private readonly OrganizationSettingsService $settings) {}

    public function start(User $actor, SamplingVisit $visit): void
    {
        // Asked for twice: one file is enough. One that never came to an end is made again.
        $free = SamplingVisit::query()->whereKey($visit->id)->where(fn ($q) => $q->whereNull('record_pdf_status')->orWhereNotIn('record_pdf_status', ['queued', 'running'])->orWhere('record_pdf_at', '<', now()->subMinutes(10)));
        if ($free->toBase()->update(['record_pdf_status' => 'queued', 'record_pdf_at' => now()]) === 0) {
            return;
        }
        $this->activity->log('field', 'field_record_exported', "Made the field record of the visit of {$visit->start_date->toDateString()} ({$visit->plan->name}) as PDF", $visit);
        MakeFieldRecord::dispatch($visit->id, $actor->id);
    }

    public function run(SamplingVisit $visit, User $actor): void
    {
        if (SamplingVisit::query()->whereKey($visit->id)->where('record_pdf_status', 'queued')->toBase()->update(['record_pdf_status' => 'running']) === 0) {
            return;
        }
        try {
            $answer = $this->worker->run(['task' => 'document', ...$this->content($visit, $actor)], null, 'labels');
            $path = TenantFiles::put((string) base64_decode($answer['file'], true), 'field-records', 'pdf');
            SamplingVisit::query()->whereKey($visit->id)->toBase()->update(['record_pdf_status' => 'completed', 'record_pdf_path' => $path, 'record_pdf_at' => now()]);
            TenantFiles::delete($visit->record_pdf_path);
            $this->live->note($visit, 'record');
        } catch (Throwable $e) {
            $this->failed($visit);
            report($e);
        }
    }

    public function failed(SamplingVisit $visit): void
    {
        SamplingVisit::query()->whereKey($visit->id)->whereIn('record_pdf_status', ['queued', 'running'])->toBase()->update(['record_pdf_status' => 'failed']) === 0 || $this->live->note($visit, 'record');
    }

    /** @return array<string, mixed> */
    public function content(SamplingVisit $visit, User $actor): array
    {
        $visit->loadMissing(['plan.project', 'team.user:id,name']);
        $zone = $this->settings->all(TenantContext::current()->organization())['timezone'];
        $time = fn (?string $at) => $at === null ? '' : Carbon::parse($at)->setTimezone($zone)->format('Y-m-d H:i');
        $words = fn (?string $text) => ucfirst(str_replace('_', ' ', (string) $text));
        $line = fn (array $parts) => implode(', ', array_filter($parts, fn ($p) => $p !== null && $p !== ''));
        $sites = $this->rows->sites($visit, true);
        $samples = $this->rows->samples($visit, $actor);
        $names = ['site' => array_column($sites, 'site_code', 'id'), 'sample' => array_column($samples, 'sample_code', 'id')];
        $about = fn (array $row) => $names['sample'][$row['sample_id'] ?? 0] ?? $names['site'][$row['site_id'] ?? 0] ?? 'Visit';
        $table = fn (string $title, array $columns, array $rows, string $empty) => [['type' => 'heading', 'text' => $title], $rows === [] ? ['type' => 'text', 'lines' => [$empty]] : ['type' => 'table', 'columns' => $columns, 'rows' => array_map(fn (array $r) => array_map(strval(...), $r), $rows)]];

        return [
            'title' => "Field record: {$visit->plan->name}", 'footer' => "{$visit->plan->project->name}. Times are in {$zone}. Made on ".now()->setTimezone($zone)->format('Y-m-d H:i')." by {$actor->name}.",
            'about' => array_values(array_filter([
                "Project: {$visit->plan->project->name}", 'Visit: '.$visit->start_date->toDateString().($visit->end_date->eq($visit->start_date) ? '' : ' to '.$visit->end_date->toDateString()).". Status: {$visit->status->label()}",
                'Started: '.($time($visit->started_at?->toIso8601String()) ?: 'no').'. Finished: '.($time($visit->finished_at?->toIso8601String()) ?: 'no'),
                'Team: '.$visit->team->map(fn ($m) => $m->user->name.($m->is_leader ? ' (leader)' : ''))->implode(', '),
                $visit->field_revision > 1 ? "Revision {$visit->field_revision}. Reopened on ".$time($visit->reopened_at?->toIso8601String()).": {$visit->reopen_reason}" : null,
                $visit->locked_at === null ? 'This record is not signed.' : null,
            ])),
            'blocks' => [
                ...$table('Sites', [['Site', 56], ['Position', 42], ['State', 28], ['Remarks', 60]], array_map(fn (array $s) => [
                    "{$s['site_code']} {$s['site_name']}", "{$s['latitude']}, {$s['longitude']}", FieldSiteStatus::from($s['progress']['status'])->label(),
                    $line([$s['progress']['reason'], $s['proposed'] === null ? null : 'Proposed in the field: '.$s['proposed']['reason'], $s['proposed'] !== null && $s['proposed']['decided_at'] === null ? 'waits for approval' : null]),
                ], $sites), 'The visit has no sites.'),
                ...$table('Samples', [['Sample', 34], ['Site and kind', 34], ['Collected', 32], ['Position', 44], ['Containers', 42]], array_map(fn (array $s) => [
                    $s['sample_code'].($s['field_code'] === null ? '' : "\nField ID {$s['field_code']}")."\n".$words($s['status']),
                    ($s['sampling_site']['site_code'] ?? '')."\n".$line([$words($s['sample_type']), $s['qc_kind'] === 'normal' ? null : $words($s['qc_kind'])]).($s['depth_top'] === null ? '' : "\n{$s['depth_top']}".($s['depth_bottom'] === null ? '' : " to {$s['depth_bottom']}")." {$s['depth_unit']}").($s['unplanned_reason'] === null ? '' : "\nNot planned: {$s['unplanned_reason']}"),
                    $line([$s['collection_date'], $s['collection_time'], $s['time_unknown_reason'] === null ? null : "time unknown: {$s['time_unknown_reason']}"]).($s['collector'] === null ? '' : "\n{$s['collector']['name']}").($s['received_at'] === null ? '' : "\nReceived by the server {$time($s['received_at'])}"),
                    $s['latitude'] === null ? 'Not captured' : "{$s['latitude']}, {$s['longitude']}\n".$line([['gps' => 'GPS', 'manual' => 'Typed by hand', 'map' => 'Set on the map'][$s['gps_source']] ?? null, $s['gps_accuracy'] === null ? null : "accuracy {$s['gps_accuracy']} m", $s['site_distance_m'] === null ? null : "{$s['site_distance_m']} m from the site"]),
                    implode("\n", array_map(fn (array $c) => $line([$words($c['type']), $c['amount'] === null ? null : "{$c['amount']} {$c['unit']}", $c['preservation_chemical'] ?? ($c['preservation_method'] === null ? null : $words($c['preservation_method'])), $c['code']]), $s['containers'])),
                ], $samples), 'No samples were collected.'),
                ...$table('Readings', [['Sample', 50], ['Reading', 50], ['Value', 36], ['Instrument', 50]], array_merge(...array_map(fn (array $s) => array_map(fn (array $r) => [$s['sample_code'], $words($r['parameter']), "{$r['value']} {$r['unit']}", $r['instrument']], $s['readings']), $samples)), 'No readings were taken.'),
                ...$table('Notes', [['About', 34], ['Written', 40], ['Note', 112]], $this->rows->notes($visit)->map(fn (array $n) => [
                    $about($n), "{$time($n['written_at'])}\n{$n['user']['name']}", implode("\n", array_filter([$line([$n['kind'] === 'note' ? null : $words($n['kind']), $words($n['mark'])]), $n['body'], $line(array_map(fn ($chosen, $key) => $words($key).': '.str_replace('_', ' ', implode(', ', $chosen)), (array) $n['choices'], array_keys((array) $n['choices'])))])),
                ])->all(), 'No notes were written.'),
                ...$table('Problems and warnings', [['About', 34], ['Level', 20], ['What', 72], ['Reason to go on', 60]], $this->rows->problems($visit)->map(fn (array $p) => [$about($p), $words($p['level']), $p['message'], $p['reason']])->all(), 'No problems were found.'),
                ...$this->photos($visit, $about, $time), ...$this->signatures($visit, $time),
            ],
        ];
    }

    /** @return list<array<string, mixed>> */
    private function photos(SamplingVisit $visit, \Closure $about, \Closure $time): array
    {
        $items = $visit->fieldPhotos()->with('user:id,name')->get()->map(fn (Attachment $p) => ['image' => base64_encode(TenantFiles::read($p->thumbnail_path) ?? ''), 'lines' => array_values(array_filter([
            $about(['site_id' => $p->attachable_type === 'sampling_site' ? $p->attachable_id : null, 'sample_id' => $p->attachable_type === 'sample' ? $p->attachable_id : null]).': '.FieldPhotoCategory::from($p->field_category->value)->label(),
            trim($time($p->captured_at?->toIso8601String())." {$p->user->name}"), $p->latitude === null ? null : (float) $p->latitude.', '.(float) $p->longitude, $p->photo_source === 'gallery' ? 'Chosen from the gallery' : null, $p->description,
        ]))])->filter(fn (array $i) => $i['image'] !== '')->values()->all();

        return [['type' => 'heading', 'text' => 'Photos'], $items === [] ? ['type' => 'text', 'lines' => ['No photos were taken.']] : ['type' => 'pictures', 'height' => 42, 'items' => $items]];
    }

    /** @return list<array<string, mixed>> */
    private function signatures(SamplingVisit $visit, \Closure $time): array
    {
        $blocks = [['type' => 'heading', 'text' => 'Field record signatures']];
        foreach ($visit->signatures()->with('user:id,name')->get() as $s) {
            $lines = [
                "{$s->printed_name}, {$s->role}".($s->user === null ? ' (not verified by login)' : ", account {$s->user->name}"), "Signed {$time($s->signed_at->toIso8601String())}, received by the server {$time($s->created_at->toIso8601String())}",
                $s->status === 'valid' ? "Revision {$s->revision}" : "Revision {$s->revision}, replaced after the visit was reopened", "SHA-256 of the record: {$s->fingerprint}",
            ];
            $blocks[] = ['type' => 'text', 'lines' => $s->method === 'typed' ? [...$lines, 'Signed with the typed name.'] : $lines];
            $image = $s->image_path === null ? null : TenantFiles::read($s->image_path);
            $image === null || $blocks[] = ['type' => 'pictures', 'height' => 20, 'items' => [['image' => base64_encode($image), 'lines' => ['']]]];
        }

        return [...$blocks, ['type' => 'text', 'lines' => count($blocks) === 1 ? ['Nobody signed yet.'] : ['A field record signature shows who confirmed this record. It is not a certified electronic signature.', 'Format of the signed text: '.FieldText::FORMAT]]];
    }
}

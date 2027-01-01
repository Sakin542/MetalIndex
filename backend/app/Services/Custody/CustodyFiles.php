<?php

namespace App\Services\Custody;

use App\Jobs\MakeCustodyForm;
use App\Models\Attachment;
use App\Models\CustodyEvent;
use App\Models\CustodyExport;
use App\Models\CustodyProblem;
use App\Models\FieldSignature;
use App\Models\HeavyMetal;
use App\Models\Sample;
use App\Models\SampleContainer;
use App\Models\SampleTransfer;
use App\Models\SampleTransferItem;
use App\Models\User;
use App\Services\Organizations\OrganizationSettingsService;
use App\Services\Projects\ProjectHistory;
use App\Services\Spatial\Worker;
use App\Services\Tracking\TrackingBoard;
use App\Services\Tracking\TrackingLive;
use App\Support\Custody\CustodyChain;
use App\Support\Custody\CustodyRecord;
use App\Support\Tenancy\TenantContext;
use App\Support\Tenancy\TenantFiles;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Throwable;

/** The chain-of-custody record of a transfer or a sample, as PDF and as CSV. */
class CustodyFiles
{
    public const NAME = 'Chain-of-custody record';

    public function __construct(private readonly Worker $worker, private readonly TrackingLive $live, private readonly ProjectHistory $history, private readonly OrganizationSettingsService $settings) {}

    public function start(User $actor, Sample|SampleTransfer $of, string $key): CustodyExport
    {
        $key = "{$actor->id}:{$key}";
        $export = DB::transaction(function () use ($actor, $of, $key) {
            if (($before = CustodyExport::query()->where('request_key', $key)->first()) !== null) {
                return $before;
            }
            $this->history->add($of, 'custody_exported', 'Made the chain-of-custody record of '.self::title($of).' as PDF');

            return CustodyExport::query()->create(['project_id' => $of->project_id, $of instanceof Sample ? 'sample_id' : 'sample_transfer_id' => $of->id, 'status' => 'queued', 'created_by' => $actor->id, 'request_key' => $key]);
        });
        $export->wasRecentlyCreated && MakeCustodyForm::dispatch($export->id);

        return $export->refresh();
    }

    public function run(CustodyExport $export): void
    {
        if (CustodyExport::query()->whereKey($export->id)->where('status', 'queued')->update(['status' => 'running']) === 0) {
            return;
        }
        try {
            $of = $export->sample_id !== null ? Sample::query()->withTrashed()->findOrFail($export->sample_id) : SampleTransfer::query()->findOrFail($export->sample_transfer_id);
            $answer = $this->worker->run(['task' => 'document', ...$this->content($of, User::query()->findOrFail($export->created_by))], null, 'labels');
            $path = TenantFiles::put((string) base64_decode($answer['file'], true), 'custody-records', 'pdf');
            CustodyExport::query()->whereKey($export->id)->update(['status' => 'completed', 'file_path' => $path]);
            $this->live->note($export->project_id, 'export', $export->id, 2, [$export->created_by]);
        } catch (Throwable $e) {
            $this->failed($export);
            report($e);
        }
    }

    public function failed(CustodyExport $export): void
    {
        CustodyExport::query()->whereKey($export->id)->whereIn('status', ['queued', 'running'])->update(['status' => 'failed']) === 0 || $this->live->note($export->project_id, 'export', $export->id, 2, [$export->created_by]);
    }

    private static function title(Sample|SampleTransfer $of): string
    {
        return $of instanceof Sample ? $of->sample_code : "the transfer {$of->number}";
    }

    /** @return Collection<int, CustodyEvent> */
    private static function events(Sample|SampleTransfer $of): Collection
    {
        return CustodyEvent::query()->when($of instanceof Sample, fn ($q) => $q->where('sample_id', $of->id), fn ($q) => $q->where('sample_transfer_id', $of->id))
            ->with([...TrackingBoard::EVENT, 'sample' => fn ($q) => $q->withTrashed()->select(['id', 'organization_id', 'project_id', 'sample_code'])])->orderBy('sample_container_id')->orderBy('sequence')->get();
    }

    private function zone(): string
    {
        return $this->settings->all(TenantContext::current()->organization())['timezone'];
    }

    /** @return array{list<string>, list<list<string>>} */
    public function csv(Sample|SampleTransfer $of): array
    {
        $zone = $this->zone();
        $time = fn (?Carbon $at) => $at?->copy()->setTimezone($zone)->format('Y-m-d H:i:s') ?? '';
        $who = fn (?array $w) => $w === null ? '' : ($w['person']['name'] ?? $w['place']['path'] ?? "{$w['outside']} (not verified by login)");

        return [
            ['sample', 'container', 'entry', 'event', 'from', 'to', 'event_time', 'server_time', 'time_zone', 'written_by', 'place', 'condition', 'temperature_c', 'seal', 'transfer', 'reason_or_note', 'corrects_entry', 'did_not_happen', 'arrived_late', 'source', 'previous_fingerprint', 'fingerprint'],
            self::events($of)->pipe(function (Collection $all) use ($time, $zone, $who) {
                $numbers = $all->pluck('sequence', 'id');

                return $all->map(function (CustodyEvent $e) use ($time, $zone, $who, $numbers) {
                    $row = TrackingBoard::event($e, true);

                    return array_map(strval(...), [$e->sample->sample_code, $e->container->number, $e->sequence, $e->type->label(), $who($row['from']), $who($row['to']), $time($e->happenedAt()), $time($e->created_at), $zone, $e->user->name, $e->location, $e->condition?->label(), $row['temperature'], $e->seal_number, $e->transfer?->number, $e->note,
                        $e->corrects_id === null ? '' : ($numbers[$e->corrects_id] ?? ''), $e->did_not_happen ? 'yes' : '', $e->is_late ? 'yes' : '', $e->source, $e->previous_fingerprint, $e->fingerprint]);
                })->all();
            }),
        ];
    }

    /** @return array<string, mixed> */
    public function content(Sample|SampleTransfer $of, User $actor): array
    {
        $zone = $this->zone();
        $time = fn (?Carbon $at) => $at?->copy()->setTimezone($zone)->format('Y-m-d H:i') ?? '';
        $line = fn (array $parts) => implode(', ', array_filter($parts, fn ($p) => $p !== null && $p !== ''));
        $words = fn (?string $text) => ucfirst(str_replace('_', ' ', (string) $text));
        $yes = fn (?bool $v, string $name) => $v === null ? null : $name.($v ? ': yes' : ': no');
        $table = fn (string $title, array $columns, array $rows, string $empty) => [['type' => 'heading', 'text' => $title], $rows === [] ? ['type' => 'text', 'lines' => [$empty]] : ['type' => 'table', 'columns' => $columns, 'rows' => array_map(fn (array $r) => array_map(strval(...), $r), array_values($rows))]];

        $of->loadMissing('project');
        $events = self::events($of);
        $ids = $of instanceof Sample ? $of->containers()->withTrashed()->pluck('id') : $of->items()->pluck('sample_container_id');
        $containers = SampleContainer::query()->withTrashed()->whereKey($ids)->with(['sample' => fn ($q) => $q->withTrashed(), 'code', 'holder:id,name', 'place', 'seals', 'parent:id,organization_id,number'])->orderBy('sample_id')->orderBy('number')->get();
        $transfers = $of instanceof SampleTransfer ? collect([$of]) : SampleTransfer::query()->whereNotNull('number')->where('state', '!=', 'draft')->whereHas('items', fn ($q) => $q->whereIn('sample_container_id', $ids))->orderBy('id')->get();
        $transfers->each->load(['sender:id,name', 'toUser:id,name', 'toLaboratory', 'fromLaboratory', 'toPlace', 'seals', 'temperatures.user:id,name', 'items.container.sample']);
        $metals = HeavyMetal::query()->pluck('name', 'id');
        $problems = CustodyProblem::query()->when($of instanceof Sample, fn ($q) => $q->where('sample_id', $of->id), fn ($q) => $q->where('sample_transfer_id', $of->id))->with(['explainer:id,name', 'container.sample'])->orderBy('id')->get();
        $name = fn (?SampleContainer $c) => $c === null ? 'Transfer' : "{$c->sample->sample_code}\nContainer {$c->number}";

        $blocks = $table('Containers', [['Sample and container', 42], ['Kind', 40], ['Preservation', 40], ['Collected', 30], ['Has it now', 34]], $containers->map(fn (SampleContainer $c) => [
            $name($c).($c->code === null ? '' : "\n{$c->code->code}"), str_replace(['Hdpe', 'Ldpe', 'Pp ', 'Ptfe'], ['HDPE', 'LDPE', 'PP ', 'PTFE'], $words($c->type)).($c->amount === null ? '' : "\n".(float) $c->amount." {$c->unit}").($c->parent === null ? '' : "\n{$words($c->sub_kind)} of container {$c->parent->number}"),
            $line([$words($c->preservation_method), $c->preservation_chemical, $c->preservation_ph === null ? null : 'pH '.(float) $c->preservation_ph, ...$c->seals->map(fn ($s) => "seal {$s->number}")->all()]),
            $time($c->sample->collected_at) ?: (string) $c->sample->collection_date?->toDateString(), $words($c->custody_state?->value)."\n".($c->holder?->name ?? $c->place?->path ?? $c->outside_holder ?? ''),
        ])->all(), 'No containers.');
        foreach ($transfers as $t) {
            $blocks = [...$blocks, ['type' => 'heading', 'text' => "Transfer {$t->number}: {$t->type->label()}, {$t->state->label()}"], ['type' => 'text', 'lines' => array_values(array_filter([
                "From {$t->sender?->name}".($t->fromLaboratory === null ? '' : " ({$t->fromLaboratory->name})").' to '.($t->toLaboratory?->name ?? $t->toPlace?->path ?? $t->toUser?->name ?? '').". Sent: {$time($t->sent_at)}. Finished: ".($time($t->completed_at) ?: 'no'),
                ($t->metal_ids ?? []) === [] ? null : 'Requested analyses: '.implode(', ', array_map(fn (int $id) => $metals[$id] ?? '?', $t->metal_ids)),
                $line([$t->transport_method, $t->carrier_name === null ? null : "carrier {$t->carrier_name}".($t->carrier_person === null ? '' : " ({$t->carrier_person}, not verified by login)"), $t->tracking_number === null ? null : "tracking number {$t->tracking_number}", $t->cooler === null ? null : "cooler {$t->cooler}", $t->cooling_method, $t->departure_temperature === null ? null : (float) $t->departure_temperature.' °C at departure', ...$t->seals->map(fn ($s) => "seal {$s->number}")->all()]) ?: null,
                $t->outside_name === null ? null : "Received by {$t->outside_name}".($t->outside_organization === null ? '' : ", {$t->outside_organization}").". Not verified by login. Proof: {$t->outside_proof}",
                $t->reason === null ? null : "Reason: {$t->reason}", $t->warning_reason === null ? null : 'Sent with warnings ('.implode(' ', $t->warnings ?? [])."): {$t->warning_reason}", $t->stop_reason === null ? null : "Stopped: {$t->stop_reason}",
                ...$t->temperatures->map(fn ($e) => 'Arrival temperature'.($e->cooler === null ? '' : " of cooler {$e->cooler}").': '.(float) $e->value." °C, thermometer {$e->thermometer}, {$time($e->measured_at)}, {$e->user->name}. Accepted: ".Receipts::words($e->range_min, $e->range_max).($e->is_outside ? '. Outside the range' : ''))->all(),
            ]))]];
            $blocks = [...$blocks, ...array_slice($table('', [['Sample and container', 42], ['Result', 34], ['Checks', 66], ['Lab number', 22], ['Reason', 22]], $t->items->map(fn (SampleTransferItem $i) => [
                $name($i->container), $i->result?->label() ?? 'Open', $line([$i->condition?->label(), $i->seal_state === null ? null : "seal {$i->seal_state}", $yes($i->label_readable, 'label readable'), $yes($i->amount_enough, 'amount enough'), $yes($i->container_correct, 'container correct'), $yes($i->preservation_ok, 'preservation correct'), $i->ph === null ? null : 'pH '.(float) $i->ph, $i->arrival_temperature === null ? null : (float) $i->arrival_temperature." °C, thermometer {$i->thermometer}"]),
                $i->laboratory_number, $i->reason,
            ])->all(), ''), 1)];
        }
        $who = fn (?string $a, ?string $b, ?string $c) => $a ?? $b ?? ($c === null ? null : "{$c} (not verified by login)");
        $titles = $events->mapWithKeys(fn (CustodyEvent $e) => [$e->id => "entry {$e->sequence}"]);
        $blocks = [...$blocks, ...$table('Handovers and other entries', [['Container', 30], ['No.', 8], ['Event', 32], ['Event, server time', 33], ['From and to', 41], ['Details', 42]], $events->map(fn (CustodyEvent $e) => [
            $name($e->container->setRelation('sample', $e->sample)), $e->sequence, ($e->corrects_id === null ? '' : 'Correction of '.($titles[$e->corrects_id] ?? 'an entry').': ').$e->type->label().($e->did_not_happen ? ' did not happen' : ''), "{$time($e->happenedAt())}\n{$time($e->created_at)}".($e->is_late ? "\nreached the server late" : ''),
            implode("\n", array_filter([($from = $who($e->previousHolder?->name, $e->fromPlace?->path, $e->from_outside)) === null ? null : "From {$from}", ($to = $who($e->toUser?->name, $e->place?->path, $e->outside_holder)) === null ? null : "To {$to}", "Written by {$e->user->name}"])),
            $line([$e->location, $e->condition?->label(), $e->temperature === null ? null : (float) $e->temperature.' °C', $e->seal_number === null ? null : "seal {$e->seal_number}", $e->transfer?->number, $e->source === 'existing' ? 'created from existing record' : null, $e->photo_path === null ? null : 'photo', $e->note]),
        ])->all(), 'No entries.'), ...$table('Problems', [['About', 42], ['What', 76], ['State', 68]], $problems->map(fn (CustodyProblem $p) => [$name($p->container), "{$p->kind->label()}\n{$p->detail}", $p->state === 'open' ? 'Open' : "Explained by {$p->explainer?->name} on {$time($p->explained_at)}: {$p->explanation}"])->all(), 'No problems were found.')];

        $wrong = collect($of instanceof Sample ? CustodyRecord::verify($of) : [])->where('ok', false);

        return [
            'title' => self::NAME.': '.($of instanceof Sample ? $of->sample_code : $of->number), 'footer' => "{$of->project->name}. Times are in {$zone}. Made on ".now()->setTimezone($zone)->format('Y-m-d H:i')." by {$actor->name}.",
            'about' => array_values(array_filter([
                "Project: {$of->project->name}", $of instanceof Sample ? "Sample: {$of->sample_code}".($of->field_code === null ? '' : ", field ID {$of->field_code}").'. '.$words($of->sample_type->value).'. Status: '.$of->status->label() : 'Containers: '.$containers->count(),
                'Made on '.now()->setTimezone($zone)->format('Y-m-d H:i')." ({$zone}) by {$actor->name}", $of instanceof Sample ? ($wrong->isEmpty() ? 'Check of the history: every entry fits its fingerprint.' : 'Check of the history: '.$wrong->map(fn (array $w) => "container {$w['number']}, entry {$w['sequence']}: {$w['why']}")->implode(' ')) : null,
            ])),
            'blocks' => [...$blocks, ...$this->photos($transfers, $time), ...$this->signatures($transfers, $time), ['type' => 'text', 'lines' => ['This record shows what was written down in MetalIndex. Entries marked "not verified by login" were written down by another person.', 'Format of the fingerprints: '.CustodyChain::FORMAT.' (SHA-256).']]],
        ];
    }

    /** @param  Collection<int, SampleTransfer>  $transfers  @return list<array<string, mixed>> */
    private function photos(Collection $transfers, \Closure $time): array
    {
        $items = Attachment::query()->where('attachable_type', 'sample_transfer')->whereIn('attachable_id', $transfers->pluck('id'))->with('user:id,name')->orderBy('id')->limit(30)->get()
            ->map(fn (Attachment $p) => ['image' => base64_encode(TenantFiles::read($p->thumbnail_path) ?? ''), 'lines' => array_values(array_filter([$transfers->firstWhere('id', $p->attachable_id)?->number, trim($time($p->created_at)." {$p->user?->name}"), $p->description]))])->filter(fn (array $i) => $i['image'] !== '')->values()->all();

        return $items === [] ? [] : [['type' => 'heading', 'text' => 'Photos'], ['type' => 'pictures', 'height' => 42, 'items' => $items]];
    }

    /** @param  Collection<int, SampleTransfer>  $transfers  @return list<array<string, mixed>> */
    private function signatures(Collection $transfers, \Closure $time): array
    {
        $blocks = [['type' => 'heading', 'text' => 'Signatures']];
        foreach (FieldSignature::query()->whereIn('sample_transfer_id', $transfers->pluck('id'))->orderBy('id')->get() as $s) {
            $blocks[] = ['type' => 'text', 'lines' => array_values(array_filter(["{$transfers->firstWhere('id', $s->sample_transfer_id)?->number}, {$s->role}: {$s->printed_name}, signed {$time($s->signed_at)}", "SHA-256 of the signed text: {$s->fingerprint}", $s->method === 'typed' ? 'Signed with the typed name.' : null]))];
            $image = $s->image_path === null ? null : TenantFiles::read($s->image_path);
            $image === null || $blocks[] = ['type' => 'pictures', 'height' => 20, 'items' => [['image' => base64_encode($image), 'lines' => ['']]]];
        }

        return count($blocks) === 1 ? [...$blocks, ['type' => 'text', 'lines' => ['Nobody signed.']]] : $blocks;
    }
}

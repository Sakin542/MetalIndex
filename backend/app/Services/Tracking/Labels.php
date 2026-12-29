<?php

namespace App\Services\Tracking;

use App\Exceptions\ApiException;
use App\Jobs\MakeLabels;
use App\Models\LabelBatch;
use App\Models\LabelBatchCode;
use App\Models\Project;
use App\Models\SampleContainer;
use App\Models\TrackingCode;
use App\Models\User;
use App\Policies\RecordPolicy;
use App\Services\Projects\ProjectHistory;
use App\Services\Projects\ProjectTransaction;
use App\Services\Spatial\Worker;
use App\Support\Projects\ProjectAccess;
use App\Support\Tenancy\TenantFiles;
use App\Support\Tracking\ContainerFilter;
use App\Support\Tracking\LabelLayout;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Throwable;

/** PDF files with labels: for containers, and for bottles that get their label before the sample exists. */
class Labels
{
    /** Labels of one PDF. */
    public const MAX = 1000;

    /** Up to here the person waits for it; more run in the queue. */
    public const AT_ONCE = 100;

    public function __construct(private readonly TrackingCodes $codes, private readonly TrackingLive $live, private readonly ProjectHistory $history, private readonly Worker $worker) {}

    /** @return array<string, list<mixed>> */
    public static function rules(): array
    {
        $custom = fn (string $side) => ['nullable', 'required_if:size,custom', 'numeric', 'between:'.implode(',', LabelLayout::LIMITS[$side])];

        return [
            'size' => ['required', Rule::in(array_keys(LabelLayout::SIZES))], 'width' => $custom('width'), 'height' => $custom('height'), 'symbols' => ['required', Rule::in(LabelLayout::SYMBOLS)],
            'fields' => ['present', 'array', 'list'], 'fields.*' => [Rule::in(LabelLayout::FIELDS), 'distinct'],
            // The first free place of a sheet that was used before.
            'start' => ['nullable', 'integer', 'min:1', 'max:21'],
        ];
    }

    /** @param  array<string, mixed>  $values  Checked with rules()  @return array<string, mixed> */
    public static function settings(array $values): array
    {
        $custom = $values['size'] === 'custom';

        return ['size' => $values['size'], 'width' => $custom ? (float) $values['width'] : null, 'height' => $custom ? (float) $values['height'] : null, 'symbols' => $values['symbols'],
            'fields' => array_values(array_intersect(LabelLayout::FIELDS, $values['fields'] ?? [])), 'start' => $values['size'] === 'a4' ? (int) ($values['start'] ?? 1) : 1];
    }

    /** @param  Builder<SampleContainer>  $containers  @param  array<string, mixed>  $settings */
    public function print(User $actor, Project $project, Builder $containers, array $settings, string $key): LabelBatch
    {
        return $this->start($actor, $project, 'create', 'containers', $settings, $key, null, function () use ($actor, $project, $containers) {
            $found = $containers->with(['code', 'sample'])->orderBy('sample_id')->orderBy('number')->limit(self::MAX + 1)->get();
            $found->isNotEmpty() || throw ApiException::unprocessable('There is no container to print a label for.', ['container_ids' => ['Choose at least one container.']]);
            // Laboratory Analysts do not make the first label of a container.
            $mayFirst = app(RecordPolicy::class)->mayCreate(ProjectAccess::for($actor), (new TrackingCode)->fill(['project_id' => $project->id]));

            return $found->map(function (SampleContainer $c) use ($mayFirst) {
                $code = $c->code ?? $this->codes->give($c, $c->sample);
                $mayFirst || $code->prints > 0 || throw ApiException::forbidden('You can only print labels again that were printed before.');

                return $code->id;
            })->all();
        });
    }

    /** @param  array<string, mixed>  $settings */
    public function preprint(User $actor, Project $project, int $count, array $settings, string $key): LabelBatch
    {
        return $this->start($actor, $project, 'manageCodes', 'preprinted', [...$settings, 'fields' => []], $key, null, fn (LabelBatch $batch) => array_map(fn (TrackingCode $c) => $c->id, $this->codes->unused($project, $actor, $batch->id, $count)), $count);
    }

    /** The same labels once more, without those whose code was replaced since. */
    public function reprint(User $actor, LabelBatch $batch, ?int $start, string $key): LabelBatch
    {
        $project = Project::query()->findOrFail($batch->project_id);
        $settings = [...$batch->settings, 'start' => $batch->settings['size'] === 'a4' ? $start ?? 1 : 1];

        return $this->start($actor, $project, 'create', $batch->kind, $settings, $key, $batch->reprint_of_id ?? $batch->id, function () use ($batch) {
            $ids = $batch->codes()->where('tracking_codes.status', '!=', TrackingCode::REPLACED)->pluck('tracking_codes.id')->all();
            $ids !== [] || throw ApiException::conflict('Every code of this file was replaced, so there is nothing to print again.');

            return $ids;
        });
    }

    /** @param  \Closure(LabelBatch): list<int>  $choose  IDs of the codes, in the order of the labels */
    private function start(User $actor, Project $project, string $ability, string $kind, array $settings, string $key, ?int $reprintOf, \Closure $choose, int $count = 0): LabelBatch
    {
        LabelLayout::of($settings)->requireRoom();
        $key = "{$actor->id}:{$key}";
        $isNew = false;
        $batch = ProjectTransaction::run($actor, $project, $ability, function (Project $project) use ($actor, $kind, $settings, $key, $reprintOf, $choose, $count, &$isNew) {
            $before = LabelBatch::query()->where('request_key', $key)->first();
            if ($before !== null) {
                return $before; // sent twice
            }
            $isNew = true;
            $batch = LabelBatch::query()->create(['project_id' => $project->id, 'kind' => $kind, 'reprint_of_id' => $reprintOf, 'settings' => $settings, 'total' => $count, 'request_key' => $key, 'created_by' => $actor->id]);
            $ids = $choose($batch);
            count($ids) <= self::MAX || throw ApiException::unprocessable('One file can have '.self::MAX.' labels at most. Choose fewer.');
            foreach (array_chunk($ids, 500) as $some) {
                LabelBatchCode::query()->toBase()->insert(array_map(fn (int $id) => ['organization_id' => $batch->organization_id, 'label_batch_id' => $batch->id, 'tracking_code_id' => $id], $some));
            }
            $batch->update(['total' => count($ids)]);
            $what = count($ids).' '.($kind === 'preprinted' ? 'pre-printed ' : '').(count($ids) === 1 ? 'label' : 'labels');
            $this->history->add($project, match (true) {
                $reprintOf !== null => 'labels_reprinted', $kind === 'preprinted' => 'labels_preprinted', default => 'labels_created'
            }, $reprintOf !== null ? "Made {$what} again" : "Made {$what}", null, ['size' => LabelLayout::SIZES[$settings['size']][0], 'labels' => count($ids)]);
            $this->live->note($project->id, 'label', $batch->id, 1);

            return $batch;
        }, $ability === 'create' ? (new LabelBatch)->fill(['project_id' => $project->id]) : null);
        $isNew && ($batch->total <= self::AT_ONCE ? $this->run($batch) : MakeLabels::dispatch($batch->id));

        return $batch->refresh();
    }

    /** Draws the file. Only one worker does it, also when the queue hands the job out twice. */
    public function run(LabelBatch $batch): void
    {
        if (LabelBatch::query()->whereKey($batch->id)->where('status', 'queued')->update(['status' => 'running']) === 0) {
            return;
        }
        $last = 0;
        try {
            $codes = $batch->codes()->with(['container.sample.samplingSite' => fn ($q) => $q->withTrashed()])->get();
            $answer = $this->worker->run([...self::job($batch->settings), 'task' => 'labels', 'labels' => $this->labels($codes, $batch)], function (int $percent) use ($batch, &$last) {
                // The worker calls every 20 ms, with 0 when it has nothing new.
                if ($percent <= $last) {
                    return;
                }
                $last = $percent;
                LabelBatch::query()->whereKey($batch->id)->update(['processed' => intdiv($batch->total * $percent, 100)]);
                $this->live->note($batch->project_id, 'label', $batch->id, 1 + $percent);
            }, 'labels');
            $path = TenantFiles::put((string) base64_decode($answer['file'], true), 'label-files', 'pdf');
            DB::transaction(function () use ($batch, $codes, $path) {
                LabelBatch::query()->whereKey($batch->id)->update(['status' => 'completed', 'processed' => $batch->total, 'file_path' => $path]);
                TrackingCode::query()->whereKey($codes->modelKeys())->increment('prints');
                $this->live->note($batch->project_id, 'label', $batch->id, 1000);
                foreach ($codes->pluck('container.sample_id')->filter()->unique() as $sample) {
                    $this->live->note($batch->project_id, 'code', $sample, TrackingLive::now());
                }
            });
        } catch (Throwable $e) {
            $this->failed($batch);
            report($e);
        }
    }

    public function failed(LabelBatch $batch): void
    {
        LabelBatch::query()->whereKey($batch->id)->whereIn('status', ['queued', 'running'])->update(['status' => 'failed']) === 0 || $this->live->note($batch->project_id, 'label', $batch->id, 1000);
    }

    /** What the drawing needs besides the labels. @param  array<string, mixed>  $settings  @return array<string, mixed> */
    public static function job(array $settings): array
    {
        $layout = LabelLayout::of($settings);

        return ['sheet' => $layout->sheet(), 'layout' => $layout->boxes(), 'start' => $settings['start']];
    }

    /** @param  Collection<int, TrackingCode>  $codes  @return list<array<string, mixed>> */
    private function labels(Collection $codes, LabelBatch $batch): array
    {
        $project = Project::query()->withTrashed()->whereKey($batch->project_id)->value('project_code');

        return $codes->map(fn (TrackingCode $c) => [
            'code' => $c->code, 'url' => LabelLayout::url($c->code),
            'lines' => $c->container === null ? [['text' => $project, 'bold' => true]] : self::lines($c->container, $batch->settings['fields']),
        ])->all();
    }

    /** The text of a label. The sample ID is always there. @param  list<string>  $fields  @return list<array{text: string, bold: bool}> */
    public static function lines(SampleContainer $c, array $fields): array
    {
        $s = $c->sample;
        $words = fn (?string $text) => ucfirst(str_replace('_', ' ', (string) $text));
        $time = $s->collection_time === null ? '' : ' '.substr($s->collection_time, 0, 5);
        $texts = [
            'container' => "Container {$c->number}, ".str_replace(['hdpe', 'ldpe', 'pp ', 'ptfe'], ['HDPE', 'LDPE', 'PP ', 'PTFE'], str_replace('_', ' ', $c->type)),
            'type' => $s->sample_type->label(),
            'date' => $s->collection_date !== null ? $s->collection_date->toDateString().$time : ($s->planned_date === null ? null : "Planned {$s->planned_date->toDateString()}"),
            'preservation' => implode(', ', array_filter([$c->preservation_method === 'none' ? 'Not preserved' : $words($c->preservation_method), $c->preservation_chemical, $c->storage_temperature === null ? null : (float) $c->storage_temperature.' °C'])),
        ];

        return [['text' => $s->sample_code, 'bold' => true], ...array_map(fn (string $t) => ['text' => $t, 'bold' => false], array_values(array_filter(array_intersect_key($texts, array_flip($fields)))))];
    }

    /** What to know before printing. @param  Builder<SampleContainer>|int  $containers  A number: of labels without a container  @return array<string, mixed> */
    public function check(Builder|int $containers, array $settings, string $project): array
    {
        $layout = LabelLayout::of($settings);
        $layout->requireRoom();
        $count = is_int($containers) ? $containers : (clone $containers)->count();
        $example = is_int($containers) ? null : (clone $containers)->with('sample')->orderBy('sample_id')->orderBy('number')->first();

        return [
            'count' => $count, 'max' => self::MAX, 'per_sheet' => $layout->perSheet(), 'pages' => (int) ceil(($settings['start'] - 1 + $count) / $layout->perSheet()),
            'warnings' => $layout->warnings(), 'layout' => $layout->boxes(), 'lines' => $example === null ? [['text' => $project, 'bold' => true]] : self::lines($example, $settings['fields']),
        ];
    }

    /** @param  array<string, mixed>  $job  The content of the file */
    public function draw(array $job): string
    {
        return (string) base64_decode($this->worker->run($job, null, 'labels')['file'], true);
    }

    /** @param  array<string, mixed>  $filter  @return Builder<SampleContainer> */
    public static function chosen(User $user, Project $project, array $filter): Builder
    {
        array_filter(array_intersect_key($filter, array_flip(['container_ids', 'sample_ids', 'sampling_visit_id']))) !== [] || throw ApiException::unprocessable('Choose containers, samples or a visit.', ['container_ids' => ['Choose containers, samples or a visit.']]);

        return ContainerFilter::query($user, $project, $filter);
    }
}

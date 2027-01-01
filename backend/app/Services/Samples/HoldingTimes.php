<?php

namespace App\Services\Samples;

use App\Enums\QcKind;
use App\Enums\SampleStatus;
use App\Enums\SampleType;
use App\Models\HeavyMetal;
use App\Models\PreservationRule;
use App\Models\Project;
use App\Models\Sample;
use App\Models\SampleContainer;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;

/** How long a sample may wait, and how it has to be kept, by the rules of the organization. Without a rule nothing is said about it. */
class HoldingTimes
{
    /** @var Collection<int, PreservationRule>|null */
    private ?Collection $rules = null;

    /** @var array<int, list<int>> project => IDs of its target metals */
    private array $metals = [];

    private ?HeavyMetal $chromiumVi = null;

    /**
     * The active rules for this type, of the metals the project looks for. A rule for all
     * metals does not cover chromium VI. @return Collection<int, PreservationRule>
     */
    public function rules(SampleType $type, int $projectId): Collection
    {
        $metals = $this->metals($projectId);
        $others = $metals === [] || array_diff($metals, [$this->chromiumVi()?->id]) !== [];

        return $this->active()->filter(fn (PreservationRule $rule) => $rule->sample_type === $type
            && ($rule->heavy_metal_id === null ? $others : $metals === [] || in_array($rule->heavy_metal_id, $metals, true)))->values();
    }

    /** Metals of the project whose holding time nobody has set for this type, by name. Only chromium VI is asked for. @return list<string> */
    public function notSet(SampleType $type, int $projectId): array
    {
        $metal = $this->chromiumVi();

        return $metal !== null && in_array($metal->id, $this->metals($projectId), true) && ! $this->hasLimit($type) ? [$metal->name] : [];
    }

    /** The same for one sample; empty when no holding time runs. @return list<string> */
    public function notSetFor(Sample $sample): array
    {
        return in_array($sample->status, SampleStatus::HOLDING, true) && ! $sample->qc_kind->isBlank() ? $this->notSet($sample->sample_type, $sample->project_id) : [];
    }

    /** The samples of notSetFor(), as a condition. @param  Builder<Sample>  $query */
    public function whereNotSet(Builder $query): void
    {
        $query->whereIn('samples.status', SampleStatus::HOLDING)
            ->whereNotIn('qc_kind', array_filter(QcKind::cases(), fn (QcKind $kind) => $kind->isBlank()))
            ->whereIn('sample_type', array_filter(SampleType::cases(), fn (SampleType $type) => ! $this->hasLimit($type)))
            ->whereIn('project_id', $this->projectsWithChromiumVi());
    }

    /** @return list<int> */
    public function projectsWithChromiumVi(): array
    {
        $metal = $this->chromiumVi();

        return $metal === null ? [] : Project::query()->withTrashed()->whereJsonContains('target_metals', $metal->id)->pluck('id')->all();
    }

    private function hasLimit(SampleType $type): bool
    {
        return $this->active()->contains(fn (PreservationRule $rule) => $rule->sample_type === $type && $rule->holding_hours !== null && $rule->heavy_metal_id === $this->chromiumVi()?->id);
    }

    /** @return Collection<int, PreservationRule> */
    private function active(): Collection
    {
        return $this->rules ??= PreservationRule::query()->where('is_active', true)->with('heavyMetal:id,symbol,name')->orderBy('id')->get();
    }

    /** @return list<int> */
    private function metals(int $projectId): array
    {
        return $this->metals[$projectId] ??= Project::query()->withTrashed()->find($projectId, ['id', 'organization_id', 'target_metals'])?->target_metals ?? [];
    }

    private function chromiumVi(): ?HeavyMetal
    {
        return $this->chromiumVi ??= HeavyMetal::query()->where('symbol', HeavyMetal::CHROMIUM_VI)->first(['id', 'name']);
    }

    /**
     * When the time starts. An unknown time counts from the start of that day: the earliest
     * it can have been, so a sample never looks fresher than it is.
     */
    public function start(Sample $sample): ?Carbon
    {
        if ($sample->collection_date === null || $sample->isPlanned()) {
            return null;
        }

        return $sample->collected_at ?? Carbon::parse($sample->collection_date->toDateString(), $sample->collected_timezone ?? config('app.timezone'))->utc();
    }

    /** @return list<array<string, mixed>> One line for each rule with a holding time, the first to end first */
    public function of(Sample $sample): array
    {
        $start = $this->start($sample);

        return $start === null ? [] : $this->rules($sample->sample_type, $sample->project_id)->whereNotNull('holding_hours')->map(fn (PreservationRule $rule) => [
            'rule_id' => $rule->id, 'metal' => $rule->heavyMetal?->symbol, 'hours' => $rule->holding_hours, 'ends_at' => $start->copy()->addHours($rule->holding_hours)->toIso8601String(),
            'source' => $rule->source, 'source_url' => $rule->source_url, 'rule_version' => $rule->version,
        ])->sortBy('hours')->values()->all();
    }

    /** For lists and counts; empty when nothing waits any more. */
    public function endsAt(Sample $sample): ?Carbon
    {
        $start = in_array($sample->status, SampleStatus::HOLDING, true) && ! $sample->qc_kind->isBlank() ? $this->start($sample) : null;
        $hours = $start === null ? null : $this->rules($sample->sample_type, $sample->project_id)->min('holding_hours');

        return $hours === null ? null : $start->copy()->addHours($hours);
    }

    /** The end for one metal. Chromium VI has a rule of its own or none; the one for all metals is never used for it. */
    public function endsFor(Sample $sample, HeavyMetal $metal): ?Carbon
    {
        $start = $this->start($sample);
        $hours = $this->active()->filter(fn (PreservationRule $rule) => $rule->sample_type === $sample->sample_type && $rule->holding_hours !== null
            && ($rule->heavy_metal_id === $metal->id || ($rule->heavy_metal_id === null && $metal->id !== $this->chromiumVi()?->id)))->min('holding_hours');

        return $start === null || $hours === null ? null : $start->copy()->addHours($hours);
    }

    /** What does not fit any rule for this type, in words; NULL when it fits one or there is none. */
    public function mismatch(Sample $sample, SampleContainer $container): ?string
    {
        $first = null;
        foreach ($this->rules($sample->sample_type, $sample->project_id) as $rule) {
            $problems = array_filter([
                ($rule->containers ?? []) !== [] && ! in_array($container->type, $rule->containers, true) ? 'container: '.implode(' or ', array_map(self::words(...), $rule->containers)) : null,
                $rule->preservation_method !== null && $container->preservation_method !== $rule->preservation_method ? 'preservation: '.self::words($rule->preservation_method) : null,
                $rule->max_ph !== null && $container->preservation_ph !== null && (float) $container->preservation_ph > (float) $rule->max_ph ? 'pH at most '.(float) $rule->max_ph : null,
                $rule->max_temperature !== null && $container->storage_temperature !== null && (float) $container->storage_temperature > (float) $rule->max_temperature ? 'storage at '.(float) $rule->max_temperature.' °C at most' : null,
            ]);
            if ($problems === []) {
                return null;
            }
            $first ??= 'The rule for '.($rule->heavyMetal?->symbol ?? 'metals').' asks for '.implode(', ', $problems)." ({$rule->source}).";
        }

        return $first;
    }

    /** After a rule or the metals of a project changed: the end is worked out again for the samples that still wait. @return Collection<int, int> project => how many */
    public function refresh(?SampleType $type, ?int $projectId = null): Collection
    {
        $this->rules = null;
        $this->metals = [];
        $changed = collect();
        Sample::query()->when($type, fn ($q) => $q->where('sample_type', $type))->when($projectId, fn ($q) => $q->where('project_id', $projectId))->whereIn('status', SampleStatus::HOLDING)->chunkById(500, function ($samples) use ($changed) {
            foreach ($samples as $sample) {
                $end = $this->endsAt($sample);
                if ($end?->timestamp !== $sample->holding_ends_at?->timestamp) {
                    // Not a change of the sample itself, so its version stays.
                    Sample::query()->whereKey($sample->id)->toBase()->update(['holding_ends_at' => $end]);
                    $changed->push(['project_id' => $sample->project_id]);
                }
            }
        });

        return $changed->countBy('project_id');
    }

    private static function words(string $value): string
    {
        return str_replace('_', ' ', $value);
    }
}

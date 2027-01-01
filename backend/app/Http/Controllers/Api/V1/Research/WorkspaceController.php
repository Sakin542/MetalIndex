<?php

namespace App\Http\Controllers\Api\V1\Research;

use App\Enums\MeasurementStatus;
use App\Enums\SampleStatus;
use App\Enums\ValidationStatus;
use App\Exceptions\ApiException;
use App\Http\Responses\ApiResponse;
use App\Models\Measurement;
use App\Models\Notification;
use App\Models\Project;
use App\Policies\RecordPolicy;
use App\Services\Research\Concentrations;
use App\Services\Research\Notifier;
use App\Services\Research\Statistics;
use App\Support\Research\ResearchModules;
use App\Support\Research\Workflow;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Http;
use Illuminate\Validation\Rule;

/** What is not one module: numbers for the overview, reviews, notifications, papers. */
class WorkspaceController extends ResearchController
{
    /** GET /research/summary: NULL where the role does not allow to look. */
    public function summary(): JsonResponse
    {
        $counts = [];
        foreach (['projects', 'sampling-sites', 'samples', 'measurements', 'analyses', 'reports', 'datasets', 'tasks'] as $name) {
            $module = ResearchModules::get($name);
            $visible = $this->access()->organization->support !== null || $this->access()->may(RecordPolicy::PERMISSIONS[$module->model][0]);
            $counts[str_replace('-', '_', $name)] = $visible ? $module->query($this->access())->when($name === 'tasks', fn ($q) => $q->where('status', 'open'))->when($name === 'projects', fn ($q) => $q->whereNot('status', 'archived'))->when($name === 'sampling-sites', fn ($q) => $q->current())->when($name === 'samples', fn ($q) => $q->environmental())->count() : null;
        }

        return ApiResponse::success([...$counts, 'unread_notifications' => $this->notificationsOf()->whereNull('read_at')->count()]);
    }

    /** GET /research/overview: the charts of the dashboard. NULL where the role does not allow to look, or without data. */
    public function overview(Concentrations $concentrations): JsonResponse
    {
        $access = $this->access();
        $query = function (string $name) use ($access) {
            $module = ResearchModules::get($name);

            return $access->organization->support !== null || $access->may(RecordPolicy::PERMISSIONS[$module->model][0]) ? $module->query($access)->reorder() : null;
        };
        $first = today()->startOfMonth()->subMonths(11);
        $perMonth = fn (?Builder $q, string $date) => $q?->where($date, '>=', $first)->toBase()->pluck($date)->countBy(fn (string $day) => substr($day, 0, 7));
        [$samples, $results] = [$perMonth($query('samples')?->environmental(), 'collection_date'), $perMonth($query('measurements'), 'measurement_date')];
        $byState = $query('measurements')?->toBase()->selectRaw('measurement_status, validation_status, count(*) as total')->groupBy('measurement_status', 'validation_status')->get();
        $count = fn (string $validation, string $measurement = 'completed') => (int) $byState->where('measurement_status', $measurement)->where('validation_status', $validation)->sum('total');
        $places = $query('samples')?->toBase()->selectRaw('status, count(*) as total')->groupBy('status')->pluck('total', 'status');

        return ApiResponse::success([
            'months' => $samples === null && $results === null ? null : array_map(function (int $i) use ($first, $samples, $results) {
                $month = $first->copy()->addMonths($i)->format('Y-m');

                return ['month' => $month, 'samples' => $samples === null ? null : $samples->get($month, 0), 'results' => $results === null ? null : $results->get($month, 0)];
            }, range(0, 11)),
            'results' => $byState === null ? null : [
                'sign_off' => (int) $byState->where('measurement_status', 'pending')->sum('total'), 'review' => $count('pending'),
                'approved' => $count('approved'), 'flagged' => $count('flagged'), 'rejected' => $count('rejected'),
            ],
            'samples' => $places === null ? null : array_map(fn (SampleStatus $s) => (int) $places->get($s->value, 0), array_column(SampleStatus::cases(), null, 'value')),
            'metals' => $byState === null ? null : $this->metals($concentrations),
            'projects' => $query('projects')?->whereNot('status', 'archived')->latest('id')->limit(5)->get()->map(fn (Project $p) => [
                'id' => $p->id, 'name' => $p->name, 'status' => $p->status->value,
                'samples' => $query('samples')?->environmental()->where('project_id', $p->id)->count(),
                'results' => $query('measurements')?->whereRelation('sample', 'project_id', $p->id)->count(),
                'approved' => $query('measurements')?->approved()->whereRelation('sample', 'project_id', $p->id)->count(),
            ])->all(),
        ]);
    }

    /** Mean of every metal compared with the usual reference: water, or soil and sediment when there is no water. */
    private function metals(Concentrations $concentrations): ?array
    {
        foreach (array_keys(Concentrations::UNIT) as $medium) {
            $standard = $concentrations->defaultReference($medium);
            $limits = $standard === null ? [] : $concentrations->limits($standard, $medium);
            $rows = $concentrations->approved($this->user(), $medium)->filter(fn (array $r) => isset($limits[$r['metal']]))->groupBy('metal')->map(fn ($g, string $metal) => [
                'metal' => $metal, 'n' => $g->count(), 'mean' => $g->avg('value'), 'limit' => $limits[$metal],
                'ratio' => $g->avg('value') / $limits[$metal], 'above' => $g->where('value', '>', $limits[$metal])->count(),
            ])->sortByDesc('ratio')->values()->all();
            if ($rows !== []) {
                return ['medium' => $medium, 'unit' => Concentrations::UNIT[$medium], 'reference' => $standard->name, 'rows' => $rows];
            }
        }

        return null;
    }

    /** GET /reviews: what waits for this person. */
    public function reviews(): JsonResponse
    {
        $this->requireView('measurements.approve', 'reports.approve');
        $access = $this->access();
        $workflow = new Workflow($access);
        $waiting = function (string $name, string $action, \Closure $limit) use ($access, $workflow) {
            $module = ResearchModules::get($name);

            return $module->query($access)->tap($limit)->with($module->with)->oldest('id')->limit(200)->get()
                ->filter(fn (Model $r) => $access->organization->support !== null || $workflow->can($r)[$action])
                ->map(fn (Model $r) => $this->present($module, $r))->values()->all();
        };

        return ApiResponse::success([
            'measurements' => $waiting('measurements', 'approve', fn ($q) => $q->where('measurement_status', MeasurementStatus::Completed)->where(fn ($q) => $q->where('validation_status', ValidationStatus::Pending)->orWhereNotNull('needs_review_since'))),
            'reports' => $waiting('reports', 'review', fn ($q) => $q->where('status', 'in_review')),
        ]);
    }

    /**
     * GET /anomalies: results outside the usual range of their metal (Tukey: 1.5 times the
     * distance between the quartiles). A hint to look again, not a judgement.
     */
    public function anomalies(): JsonResponse
    {
        $this->requireView('anomalies.review');
        $module = ResearchModules::get('measurements');
        $groups = $module->query($this->access())->whereNotIn('validation_status', [ValidationStatus::Rejected])->with($module->with)->get()
            ->groupBy(fn (Measurement $m) => $m->heavyMetal->code().'|'.Concentrations::mediumOf($m));
        $found = [];

        foreach ($groups as $key => $results) {
            $medium = explode('|', $key)[1];
            $values = $medium === '' ? [] : array_filter($results->mapWithKeys(fn (Measurement $m) => [$m->id => Concentrations::value($m, $medium)])->all(), fn ($v) => $v !== null);
            [$low, $high] = Statistics::usualRange(array_values($values)) ?? [null, null];
            foreach ($low === null ? [] : $results as $result) {
                $value = $values[$result->id] ?? null;
                if ($value !== null && ($value < $low || $value > $high)) {
                    $found[] = [...$this->present($module, $result), 'usual_range' => ['low' => max(0, $low), 'high' => $high, 'unit' => Concentrations::UNIT[$medium], 'results' => count($values)]];
                }
            }
        }

        return ApiResponse::success($found);
    }

    /** GET /notifications */
    public function notifications(Request $request): JsonResponse
    {
        $request->validate(['page' => ['integer', 'min:1']]);
        $page = $this->notificationsOf()->reorder()->latest()->latest('id')->paginate(20);

        return ApiResponse::success($page->getCollection()->map(Notifier::present(...))->all(), meta: [
            'current_page' => $page->currentPage(), 'per_page' => 20, 'total' => $page->total(), 'last_page' => $page->lastPage(), 'from' => $page->firstItem(), 'to' => $page->lastItem(),
            'unread' => $this->notificationsOf()->whereNull('read_at')->count(),
        ]);
    }

    /** POST /notifications/read {id?}: one, or all. */
    public function readNotifications(Request $request): JsonResponse
    {
        $id = $request->validate(['id' => ['nullable', 'uuid']])['id'] ?? null;
        $this->notificationsOf()->whereNull('read_at')->when($id !== null, fn ($q) => $q->whereKey($id))->get()
            ->each(fn (Notification $n) => $n->forceFill(['read_at' => now()])->save());

        return ApiResponse::success(message: 'Marked as read.');
    }

    private function notificationsOf()
    {
        // Only messages of the current organization, not of the platform or of another one.
        return $this->user()->notifications()->whereNotNull('organization_id');
    }

    /** GET /auth/notification-preferences */
    public function notificationPreferences(): JsonResponse
    {
        return ApiResponse::success($this->mutedAndKinds());
    }

    /** PUT /auth/notification-preferences {muted: [kind]} */
    public function updateNotificationPreferences(Request $request): JsonResponse
    {
        $muted = $request->validate(['muted' => ['present', 'array'], 'muted.*' => ['string', 'distinct', Rule::in(array_keys(Notifier::KINDS))]])['muted'];
        $this->user()->preferences()->updateOrCreate([], ['muted_notifications' => array_values($muted)]);

        return ApiResponse::success($this->mutedAndKinds(), 'Your notification settings were saved.');
    }

    private function mutedAndKinds(): array
    {
        $user = $this->user();
        $kinds = array_filter(Notifier::KINDS, fn (array $kind) => $kind[1] === null || $user->hasPermission($kind[1]));

        return ['muted' => $user->preferences()->first()?->muted_notifications ?? [], 'kinds' => array_map(fn ($slug, $kind) => ['kind' => $slug, 'label' => $kind[0]], array_keys($kinds), $kinds)];
    }

    /**
     * GET /papers?query=: search in OpenAlex, a public catalogue of research papers. Only the
     * words typed here leave the platform: no name, organization or project.
     */
    public function papers(Request $request): JsonResponse
    {
        $this->requirePermission('ai.documents.search');
        $query = $request->validate(['query' => ['required', 'string', 'min:3', 'max:200']])['query'];

        try {
            $answer = Http::timeout(10)->acceptJson()->get('https://api.openalex.org/works', [
                'search' => $query, 'per-page' => 20, 'select' => 'id,display_name,publication_year,doi,authorships,cited_by_count,primary_location',
            ]);
        } catch (ConnectionException) {
            $answer = null;
        }
        if ($answer === null || ! $answer->successful()) {
            throw new ApiException('The paper catalogue does not answer. Please try again later.', 502);
        }

        return ApiResponse::success(array_map(fn (array $w) => [
            'title' => $w['display_name'] ?? 'Untitled', 'year' => $w['publication_year'] ?? null, 'cited_by' => $w['cited_by_count'] ?? 0,
            'authors' => implode(', ', array_filter(array_map(fn ($a) => $a['author']['display_name'] ?? null, array_slice($w['authorships'] ?? [], 0, 8)))),
            'journal' => $w['primary_location']['source']['display_name'] ?? null,
            'doi' => preg_match('#^https://doi\.org/(.+)$#', $w['doi'] ?? '', $m) === 1 ? $m[1] : null,
        ], $answer->json('results') ?? []));
    }
}

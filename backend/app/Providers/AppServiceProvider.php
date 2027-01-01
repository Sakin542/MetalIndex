<?php

namespace App\Providers;

use App\Enums\ProjectStatus;
use App\Models;
use App\Models\User;
use App\Policies\LaboratoryPolicy;
use App\Policies\MetalPolicy;
use App\Policies\RecordPolicy;
use App\Services\Custody\Ledger;
use App\Services\Laboratory\LaboratoryLive;
use App\Services\Laboratory\LimitComparison;
use App\Services\Map\Places\NominatimSearch;
use App\Services\Map\Places\NoPlaceSearch;
use App\Services\Map\Places\PlaceSearch;
use App\Services\Metals\MetalLive;
use App\Services\Samples\HoldingTimes;
use App\Services\Samples\SampleLive;
use App\Services\Spatial\LiveUpdates;
use App\Services\Tracking\TrackingCodes;
use App\Services\Field\FieldLive;
use App\Services\Tracking\TrackingLive;
use App\Services\Units\UnitPreferences;
use App\Support\Organizations\OrganizationAccess;
use App\Support\Tenancy\TenantContext;
use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\Relation;
use Illuminate\Http\Request;
use Illuminate\Queue\Events\JobExceptionOccurred;
use Illuminate\Queue\Events\JobProcessed;
use Illuminate\Queue\Events\JobProcessing;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\ServiceProvider;
use Illuminate\Validation\Rules\Password;

class AppServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        // One per request and per queued job, never shared between them.
        $this->app->scoped(TenantContext::class);
        $this->app->scoped(LiveUpdates::class);
        $this->app->scoped(SampleLive::class);
        $this->app->scoped(TrackingLive::class);
        $this->app->scoped(FieldLive::class);
        $this->app->scoped(Ledger::class);
        $this->app->scoped(MetalLive::class);
        $this->app->scoped(LaboratoryLive::class);
        $this->app->scoped(LimitComparison::class); // remembers the limits of one request
        $this->app->scoped(UnitPreferences::class);

        // Another place search: write a class for it and choose it here.
        $this->app->bind(PlaceSearch::class, fn () => match (config('map.search.provider')) {
            'nominatim' => new NominatimSearch(config('map.search')),
            default => new NoPlaceSearch,
        });
    }

    public function boot(): void
    {
        $this->configureRateLimiting();
        $this->configurePasswordRules();
        $this->configureGates();
        $this->configureMorphMap();
        $this->configureQueue();
        $this->configureLiveUpdates();
        $this->configureSampleMessages();
        $this->configureMetalMessages();

        // {organization} in a route checks access first; everything below it is looked up inside it.
        Route::bind('organization', fn (string $id) => OrganizationAccess::bind(request(), $id));

        // Outside production, fail loudly on lazy loading (N+1 queries),
        // silently discarded attributes and missing attributes.
        Model::shouldBeStrict(! $this->app->isProduction());
    }

    /**
     * The "api" limiter used by every API route (see bootstrap/app.php).
     * Keyed by user once authentication exists, by IP address until then.
     */
    private function configureRateLimiting(): void
    {
        RateLimiter::for('api', function (Request $request) {
            return Limit::perMinute(config('metalindex.api.rate_limit'))
                ->by($request->user()?->getAuthIdentifier() ?: $request->ip());
        });

        // Register / login, per IP. Login additionally locks an email + IP pair
        // after AUTH_LOGIN_MAX_ATTEMPTS failures (AuthService).
        RateLimiter::for('auth', fn (Request $request) => Limit::perMinute(10)->by('auth|'.$request->ip()));

        // Forgot / reset / change password: per IP, and per email address when given.
        RateLimiter::for('password-reset', fn (Request $request) => [
            Limit::perMinute(5)->by('password|ip|'.$request->ip()),
            Limit::perHour(10)->by('password|email|'.(is_string($request->input('email'))
                ? mb_strtolower($request->input('email'))
                : $request->ip())),
        ]);

        // Verification links and resend requests.
        RateLimiter::for('verification', fn (Request $request) => Limit::perMinute(6)
            ->by('verify|'.($request->user()?->getAuthIdentifier() ?: $request->ip())));

        // Sending invitations, per administrator; opening and accepting them, per IP.
        RateLimiter::for('invitations', fn (Request $request) => Limit::perMinute(20)
            ->by('invite|'.($request->user()?->getAuthIdentifier() ?: $request->ip())));

        RateLimiter::for('role-requests', fn (Request $request) => Limit::perHour(5)
            ->by('role-request|'.$request->user()?->getAuthIdentifier()));

        // Requests that check the current password again, so a stolen session cannot guess it.
        // A page of the user list loads many photos; they must not use up the api limit.
        RateLimiter::for('photos', fn (Request $request) => Limit::perMinute(600)
            ->by('photos|'.($request->user()?->getAuthIdentifier() ?: $request->ip())));

        // Moving a map asks for many small answers; they must not use up the api limit.
        RateLimiter::for('map', fn (Request $request) => Limit::perMinute(config('map.limits.requests_per_minute'))
            ->by('map|'.($request->user()?->getAuthIdentifier() ?: $request->ip())));
        RateLimiter::for('uploads', fn (Request $request) => Limit::perMinute(20)->by('uploads|'.$request->user()?->getAuthIdentifier()));
        // Places of an outside service; also for visitors of the public map.
        RateLimiter::for('places', fn (Request $request) => Limit::perMinute(15)->by('places|'.($request->user()?->getAuthIdentifier() ?: $request->ip())));

        // The search asks an outside service.
        RateLimiter::for('papers', fn (Request $request) => Limit::perMinute(20)->by('papers|'.$request->user()?->getAuthIdentifier()));

        RateLimiter::for('sensitive', fn (Request $request) => Limit::perMinute(10)
            ->by('sensitive|'.$request->user()?->getAuthIdentifier()));
    }

    /**
     * Short, stable aliases stored in polymorphic columns (attachments.attachable_type,
     * activity_logs.subject_type, notifications.notifiable_type) instead of PHP class
     * names, so renaming a class never orphans those rows.
     */
    private function configureMorphMap(): void
    {
        Relation::morphMap([
            'user' => Models\User::class,
            'organization' => Models\Organization::class,
            'project' => Models\Project::class,
            'sampling_site' => Models\SamplingSite::class,
            'site_depth' => Models\SiteDepth::class,
            'site_note' => Models\SiteNote::class,
            'sampling_plan' => Models\SamplingPlan::class,
            'sampling_visit' => Models\SamplingVisit::class,
            'sample' => Models\Sample::class,
            'sample_container' => Models\SampleContainer::class,
            'sample_reading' => Models\SampleReading::class,
            'sample_status_change' => Models\SampleStatusChange::class,
            'sample_import' => Models\SampleImport::class,
            'tracking_code' => Models\TrackingCode::class,
            'label_batch' => Models\LabelBatch::class,
            'custody_event' => Models\CustodyEvent::class,
            'check_list' => Models\CheckList::class,
            'storage_place' => Models\StoragePlace::class,
            'temperature_entry' => Models\TemperatureEntry::class,
            'custody_seal' => Models\CustodySeal::class,
            'analysis_use' => Models\AnalysisUse::class,
            'disposal' => Models\Disposal::class,
            'custody_problem' => Models\CustodyProblem::class,
            'custody_export' => Models\CustodyExport::class,
            'laboratory_member' => Models\LaboratoryMember::class,
            'laboratory_authorization' => Models\LaboratoryAuthorization::class,
            'instrument_calibration' => Models\InstrumentCalibration::class,
            'laboratory_method' => Models\LaboratoryMethod::class,
            'laboratory_method_version' => Models\LaboratoryMethodVersion::class,
            'accreditation_body' => Models\AccreditationBody::class,
            'accreditation' => Models\Accreditation::class,
            'accreditation_check' => Models\AccreditationCheck::class,
            'laboratory_report' => Models\LaboratoryReport::class,
            'field_note' => Models\FieldNote::class,
            'field_signature' => Models\FieldSignature::class,
            'preservation_rule' => Models\PreservationRule::class,
            'saved_filter' => Models\SavedFilter::class,
            'measurement' => Models\Measurement::class,
            'laboratory' => Models\Laboratory::class,
            'standard' => Models\Standard::class,
            'pollution_index' => Models\PollutionIndex::class,
            'index_result' => Models\IndexResult::class,
            'qaqc_record' => Models\QAQCRecord::class,
            'report' => Models\Report::class,
            'dataset' => Models\Dataset::class,
            'analysis' => Models\Analysis::class,
            'research_note' => Models\ResearchNote::class,
            'citation' => Models\Citation::class,
            'sample_transfer' => Models\SampleTransfer::class,
            'instrument' => Models\Instrument::class,
            'analytical_method' => Models\AnalyticalMethod::class,
            'attachment' => Models\Attachment::class,
            'project_task' => Models\ProjectTask::class,
            'project_objective' => Models\ProjectObjective::class,
            'project_study_area' => Models\ProjectStudyArea::class,
            'project_milestone' => Models\ProjectMilestone::class,
            'role' => Models\Role::class,
            'department' => Models\Department::class,
            'team' => Models\Team::class,
            'map_layer' => Models\MapLayer::class,
            'map_view' => Models\MapView::class,
            'spatial_analysis' => Models\SpatialAnalysis::class,
            'user_invitation' => Models\UserInvitation::class,
            'role_request' => Models\RoleRequest::class,
            'support_access' => Models\SupportAccess::class,
            'heavy_metal' => Models\HeavyMetal::class,
            'metal_group' => Models\MetalGroup::class,
        ]);
    }

    /**
     * A queued job (or queued mail, notification, listener) runs in the organization that
     * queued it, and the context is put back afterwards, so the next job starts clean.
     */
    private function configureQueue(): void
    {
        Queue::createPayloadUsing(fn () => ['organization_id' => TenantContext::current()->id()]);

        /** @var \WeakMap<object, array{TenantContext, array<int, mixed>}> $running */
        $running = new \WeakMap;
        $finish = function (JobProcessed|JobExceptionOccurred $event) use ($running) {
            if (isset($running[$event->job])) {
                [$context, $before] = $running[$event->job];
                $context->restore($before);
                unset($running[$event->job]);
            }
        };

        Queue::before(function (JobProcessing $event) use ($running) {
            $context = TenantContext::current();
            $running[$event->job] = [$context, $context->enter($event->job->payload()['organization_id'] ?? null)];
        });
        Queue::after($finish);
        Queue::exceptionOccurred($finish);
    }

    /** Every saved change that a spatial analysis can be made from. What it concerns is found out after the commit. */
    private function configureLiveUpdates(): void
    {
        $live = fn (): LiveUpdates => $this->app->make(LiveUpdates::class);
        $approved = fn (Models\Measurement $m): bool => in_array('approved', [$m->getRawOriginal('validation_status'), $m->validation_status->value], true);

        // In "updated" the record is saved, and still knows what it was before.
        Models\Measurement::updated(fn (Models\Measurement $m) => $m->isDirty(['validation_status', 'measured_value', 'value_qualifier', 'unit', 'detection_limit', 'analytical_method_id', 'heavy_metal_id', 'sample_id']) ? $live()->measurement($m, $approved($m)) : null);
        Models\Measurement::created(fn (Models\Measurement $m) => $live()->measurement($m, $approved($m)));
        Models\Measurement::deleted(fn (Models\Measurement $m) => $live()->measurement($m, $approved($m)));
        Models\QAQCRecord::saved(fn (Models\QAQCRecord $r) => $r->measurement_id === null || $r->measurement === null ? null : $live()->measurement($r->measurement, $approved($r->measurement)));
        Models\QAQCRecord::deleted(fn (Models\QAQCRecord $r) => $r->measurement_id === null || $r->measurement === null ? null : $live()->measurement($r->measurement, $approved($r->measurement)));
        Models\IndexResult::saved(fn (Models\IndexResult $r) => $r->sample_id === null ? null : $live()->index($r->sample_id, $r->pollution_index_id));
        Models\Sample::updated(fn (Models\Sample $s) => $s->isDirty(['project_id', 'sampling_site_id', 'sample_type', 'collection_date', 'sample_depth', 'depth_unit', 'qc_kind']) ? $live()->sample($s) : null);
        Models\Sample::deleted(fn (Models\Sample $s) => $live()->sample($s));
        Models\Sample::restored(fn (Models\Sample $s) => $live()->sample($s));
        Models\SamplingSite::updated(fn (Models\SamplingSite $s) => $s->isDirty(['latitude', 'longitude']) ? $live()->site($s, 'A site was moved') : null);
        Models\SamplingSite::deleted(fn (Models\SamplingSite $s) => $live()->site($s, 'A site was removed'));
        Models\SamplingSite::restored(fn (Models\SamplingSite $s) => $live()->site($s, 'A site was restored'));
        Models\MapLayer::updated(fn (Models\MapLayer $l) => $l->wasChanged(['current_version_id', 'status']) ? $live()->dependency($l) : null);
        Models\StandardLimit::updated(fn (Models\StandardLimit $l) => $live()->dependency($l));
        Models\ProjectStudyArea::saved(fn (Models\ProjectStudyArea $a) => $a->wasRecentlyCreated || $a->wasChanged('boundary') ? $live()->dependency($a) : null);
        Models\Project::updated(fn (Models\Project $p) => $p->wasChanged('status') && $p->status === ProjectStatus::Active ? $live()->reopened($p) : null);
    }

    /** Whatever changes a sample (form, status, transfer, import), open pages hear about it. */
    private function configureSampleMessages(): void
    {
        $live = fn (): SampleLive => $this->app->make(SampleLive::class);

        Models\Sample::created(fn (Models\Sample $s) => $live()->note($s, 'created'));
        Models\Sample::updated(fn (Models\Sample $s) => $live()->note($s, $s->isDirty('status') ? 'status' : 'updated'));
        Models\Sample::deleted(fn (Models\Sample $s) => $live()->note($s, 'deleted'));
        Models\SampleContainer::created(fn (Models\SampleContainer $c) => $this->app->make(TrackingCodes::class)->give($c));
        // The metals of a project decide which holding times count.
        Models\Project::updated(function (Models\Project $project) use ($live) {
            if ($project->isDirty('target_metals')) {
                $this->app->make(HoldingTimes::class)->refresh(null, $project->id);
                DB::afterCommit(fn () => $live()->many($project->id));
            }
        });
    }

    /**
     * The counts, limits, rules and targets that pages about metals show. No metal is named for
     * a result: who may not see the sample must not learn from a message what was found.
     */
    private function configureMetalMessages(): void
    {
        $live = fn (): MetalLive => $this->app->make(MetalLive::class);

        $results = fn (Models\Measurement $m) => $live()->usage($m->organization_id, null, 'results');
        Models\Measurement::created($results);
        Models\Measurement::deleted($results);
        Models\Measurement::updated(fn (Models\Measurement $m) => $m->isDirty(['heavy_metal_id', 'validation_status']) ? $results($m) : null);
        foreach (['saved', 'deleted'] as $event) {
            Models\StandardLimit::{$event}(fn (Models\StandardLimit $l) => $live()->usage($l->organization_id, $l->heavy_metal_id, 'limits'));
            Models\PreservationRule::{$event}(fn (Models\PreservationRule $r) => $live()->usage($r->organization_id, $r->heavy_metal_id, 'rules'));
        }
        Models\Project::updated(fn (Models\Project $p) => $p->isDirty(['target_metals', 'environments', 'status']) ? $live()->targets($p) : null);
        foreach (['created', 'deleted', 'restored'] as $event) {
            Models\Project::{$event}(fn (Models\Project $p) => ($p->target_metals ?? []) === [] ? null : $live()->usage($p->organization_id, null, 'projects'));
        }
    }

    /**
     * Permission names (resource.action) work as abilities everywhere:
     * can:users.view on a route, Gate::authorize('users.view'), $user->can(...).
     * An unknown name is always refused. Abilities without a dot are policies.
     */
    private function configureGates(): void
    {
        Gate::before(fn (User $user, string $ability) => str_contains($ability, '.')
            ? $user->hasPermission($ability)
            : null);

        foreach (array_keys(RecordPolicy::PERMISSIONS) as $model) {
            Gate::policy($model, RecordPolicy::class);
        }
        Gate::policy(Models\HeavyMetal::class, MetalPolicy::class);
        foreach ([Models\Laboratory::class, Models\Instrument::class, Models\AnalyticalMethod::class] as $model) {
            Gate::policy($model, LaboratoryPolicy::class);
        }
    }

    /**
     * Password strength policy used by Password::defaults() (STEP 04 registration
     * and password reset). Production additionally rejects passwords found in
     * known data breaches (checked through the k-anonymous HaveIBeenPwned API).
     */
    private function configurePasswordRules(): void
    {
        Password::defaults(function () {
            $rule = Password::min(12)->letters()->mixedCase()->numbers()->symbols()->max(128);

            return $this->app->isProduction() ? $rule->uncompromised() : $rule;
        });
    }
}

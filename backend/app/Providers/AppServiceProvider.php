<?php

namespace App\Providers;

use App\Models;
use App\Models\User;
use App\Support\Organizations\OrganizationAccess;
use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\Relation;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\ServiceProvider;
use Illuminate\Validation\Rules\Password;

class AppServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        //
    }

    public function boot(): void
    {
        $this->configureRateLimiting();
        $this->configurePasswordRules();
        $this->configureGates();
        $this->configureMorphMap();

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
            'sample' => Models\Sample::class,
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
            'role' => Models\Role::class,
            'department' => Models\Department::class,
            'team' => Models\Team::class,
            'user_invitation' => Models\UserInvitation::class,
            'role_request' => Models\RoleRequest::class,
        ]);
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

<?php

namespace App\Providers;

use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\RateLimiter;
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

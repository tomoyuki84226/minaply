<?php

namespace App\Providers;

use App\Http\Middleware\EnsureBrowserId;
use App\Models\User;
use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Console\Events\CommandStarting;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\ServiceProvider;

class AppServiceProvider extends ServiceProvider
{
    /**
     * Register any application services.
     */
    public function register(): void
    {
        //
    }

    /**
     * Bootstrap any application services.
     */
    public function boot(): void
    {
        Gate::define('moderate', fn (User $user): bool => $user->isModerator());

        $this->registerAuthenticationRateLimiters();

        Event::listen(CommandStarting::class, function (CommandStarting $event): void {
            $command = (string) $event->command;
            $usesDatabaseSchema = str_starts_with($command, 'migrate')
                || in_array($command, ['schema:dump', 'db:wipe'], true);

            if (! $usesDatabaseSchema || config('database.default') !== 'pgsql') {
                return;
            }

            DB::setDefaultConnection('pgsql_direct');

            if ($event->input->hasOption('database')) {
                $event->input->setOption('database', 'pgsql_direct');
            }
        });
    }

    private function registerAuthenticationRateLimiters(): void
    {
        RateLimiter::for('oauth-start', fn (Request $request): array => $this->authenticationLimits(
            $request,
            'oauth_start',
            1,
        ));

        RateLimiter::for('oauth-callback', fn (Request $request): array => $this->authenticationLimits(
            $request,
            'oauth_callback',
            5,
        ));
    }

    /** @return array<int, Limit> */
    private function authenticationLimits(
        Request $request,
        string $configuration,
        int $shortWindowMinutes,
    ): array {
        $browserId = (string) $request->attributes->get(EnsureBrowserId::REQUEST_ATTRIBUTE);
        $browserKey = hash('sha256', $browserId);
        $ipKey = hash('sha256', (string) $request->ip());

        return [
            Limit::perMinutes(
                $shortWindowMinutes,
                (int) config("auth_rate_limit.{$configuration}.browser.short_window"),
            )->by("browser-short-window:{$browserKey}"),
            Limit::perHour((int) config("auth_rate_limit.{$configuration}.browser.per_hour"))
                ->by("browser-hour:{$browserKey}"),
            Limit::perMinutes(
                $shortWindowMinutes,
                (int) config("auth_rate_limit.{$configuration}.ip.short_window"),
            )->by("ip-short-window:{$ipKey}"),
            Limit::perHour((int) config("auth_rate_limit.{$configuration}.ip.per_hour"))
                ->by("ip-hour:{$ipKey}"),
        ];
    }
}

<?php

namespace BlazingSun\Gdpr;

use BlazingSun\Gdpr\Consent\Catalog;
use BlazingSun\Gdpr\Consent\ConsentSigner;
use BlazingSun\Gdpr\Consent\ConsentState;
use BlazingSun\Gdpr\Console\RetentionCommand;
use BlazingSun\Gdpr\Http\Middleware\BlockScripts;
use BlazingSun\Gdpr\Support\Ip;
use Illuminate\Auth\Events\Login;
use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Contracts\Http\Kernel;
use Illuminate\Cookie\Middleware\EncryptCookies;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Blade;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\ServiceProvider;

class GdprServiceProvider extends ServiceProvider
{
    private const ROOT = __DIR__.'/..';

    public function register(): void
    {
        $this->mergeConfigFrom(self::ROOT.'/config/gdpr.php', 'gdpr');

        // Scoped: settings are re-read for every request/job (Octane, queues).
        $this->app->scoped(Settings::class);
        $this->app->scoped(Catalog::class);
        $this->app->singleton(GdprManager::class);
        $this->app->singleton(ConsentSigner::class, fn ($app) => new ConsentSigner((string) $app['config']->get('app.key')));
        $this->app->bind(ConsentState::class);
    }

    public function boot(): void
    {
        $this->loadViewsFrom(self::ROOT.'/resources/views', 'gdpr');
        $this->loadJsonTranslationsFrom(self::ROOT.'/lang');
        // Published copies (lang/vendor/gdpr/*.json) override the package's.
        $this->loadJsonTranslationsFrom($this->app->langPath('vendor/gdpr'));
        $this->loadMigrationsFrom(self::ROOT.'/database/migrations');

        $this->registerPublishing();
        $this->registerRateLimiters();
        $this->registerHttp();
        $this->registerBlade();

        Event::listen(Login::class, function (Login $event) {
            // Inactive-account clock (§7.4): a sign-in restarts it and cancels a pending warning. Only for the
            // package's user model: another guard (e.g. a separate admins table) has no such columns.
            if (! is_a($event->user, (string) config('gdpr.user_model'))) {
                return;
            }
            $event->user->forceFill(['gdpr_last_seen_at' => now(), 'gdpr_inactive_warned_at' => null])->saveQuietly();
        });

        if ($this->app->runningInConsole()) {
            $this->commands([RetentionCommand::class]);
        }
        // In-process (not ->command()): shared hosts such as Hostinger disable proc_open, so a child process never starts.
        $this->callAfterResolving(Schedule::class, fn (Schedule $schedule) => $schedule
            ->call(fn () => Artisan::call('gdpr:retention'))->name('gdpr:retention')->daily());
    }

    private function registerPublishing(): void
    {
        $this->publishes([self::ROOT.'/config/gdpr.php' => config_path('gdpr.php')], 'gdpr-config');
        $this->publishesMigrations([self::ROOT.'/database/migrations' => database_path('migrations')], 'gdpr-migrations');
        $this->publishes([self::ROOT.'/lang' => $this->app->langPath('vendor/gdpr')], 'gdpr-lang');
        $this->publishes([self::ROOT.'/resources/views' => resource_path('views/vendor/gdpr')], 'gdpr-views');
    }

    private function registerRateLimiters(): void
    {
        $limit = fn (string $name) => config("gdpr.rate_limits.$name");

        RateLimiter::for('gdpr-consent', function (Request $request) use ($limit) {
            [$attempts, $minutes] = $limit('consent');

            return Limit::perMinutes($minutes, $attempts)->by('gdpr-consent|'.Ip::limiterKey($request->ip()));
        });
        RateLimiter::for('gdpr-guest-request', function (Request $request) use ($limit) {
            [$attempts, $minutes] = $limit('guest_request');
            $email = strtolower((string) ($request->user()?->email ?? $request->input('email')));

            return [
                Limit::perMinutes($minutes, $attempts)->by('gdpr-request-ip|'.Ip::limiterKey($request->ip())),
                Limit::perMinutes($minutes, $attempts)->by('gdpr-request-email|'.hash('sha256', $email)),
            ];
        });
        RateLimiter::for('gdpr-delete-account', function (Request $request) use ($limit) {
            [$attempts, $minutes] = $limit('delete_account');

            return Limit::perMinutes($minutes, $attempts)->by('gdpr-delete|'.($request->user()?->getAuthIdentifier() ?? Ip::limiterKey($request->ip())));
        });
    }

    private function registerHttp(): void
    {
        // The browser writes the consent cookie; Laravel must not try to decrypt it.
        EncryptCookies::except(config('gdpr.cookie_name', 'gdpr_consent'));

        if (config('gdpr.routes.enabled', true)) {
            $this->loadRoutesFrom(self::ROOT.'/routes/gdpr.php');
        }
        if (config('gdpr.register_middleware', true)) {
            // Through the HTTP kernel: it re-syncs its groups to the router, which would drop a router-only push.
            $this->app->make(Kernel::class)->appendMiddlewareToGroup('web', BlockScripts::class);
        }
    }

    private function registerBlade(): void
    {
        // @gdprAllowed('statistics') … @endgdprAllowed — server-side check of the signed consent cookie.
        Blade::if('gdprAllowed', fn (string $key) => config('gdpr.enabled') && ConsentState::forRequest(request())->has($key));
    }
}

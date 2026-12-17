<?php

namespace BlazingSun\Gdpr\Tests;

use BlazingSun\Gdpr\GdprServiceProvider;
use BlazingSun\Gdpr\Tests\Fixtures\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Route;
use Orchestra\Testbench\TestCase as Orchestra;

abstract class TestCase extends Orchestra
{
    use RefreshDatabase;

    protected function getPackageProviders($app): array
    {
        return [GdprServiceProvider::class];
    }

    protected function defineEnvironment($app): void
    {
        $app['config']->set('app.key', 'base64:'.base64_encode(str_repeat('k', 32)));
        $app['config']->set('gdpr.user_model', User::class);
        $app['config']->set('mail.default', 'array');
        $app['config']->set('mail.from', ['address' => 'site@example.test', 'name' => 'Site']);
        $app['view']->addLocation(__DIR__.'/Fixtures/views');
    }

    protected function defineDatabaseMigrations(): void
    {
        // Sorted before the package's migrations, which add the profile columns to it.
        $this->loadMigrationsFrom(__DIR__.'/Fixtures/migrations');
    }

    protected function defineRoutes($router): void
    {
        Route::middleware('web')->get('/page', fn () => view('gdpr-test::page'))->name('test.page');
        Route::middleware('web')->get('/login', fn () => 'login')->name('login');
    }

    protected function setUp(): void
    {
        parent::setUp();
        Gate::define('admin', fn ($user) => (bool) $user->is_admin);
        $this->app['view']->addNamespace('gdpr-test', __DIR__.'/Fixtures/views');
    }

    protected function makeUser(array $attributes = []): User
    {
        static $n = 0;
        $n++;

        return User::create($attributes + [
            'username' => 'user'.$n,
            'email' => 'user'.$n.'@example.test',
            'password' => 'secret-password',
            'email_verified_at' => now(),
        ]);
    }

    protected function makeAdmin(): User
    {
        $user = $this->makeUser();
        $user->forceFill(['is_admin' => true])->save();

        return $user;
    }
}

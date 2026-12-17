<?php

namespace BlazingSun\Gdpr\Facades;

use BlazingSun\Gdpr\GdprManager;
use Illuminate\Support\Facades\Facade;

/**
 * @method static void exporter(string $key, callable $callback, ?string $label = null)
 * @method static void eraser(string $key, callable $callback)
 * @method static array export(?\Illuminate\Database\Eloquent\Model $user, ?string $email = null)
 * @method static string exportZip(?\Illuminate\Database\Eloquent\Model $user, ?string $email = null)
 * @method static void erase(\Illuminate\Database\Eloquent\Model $user)
 * @method static bool isAdmin(?\Illuminate\Database\Eloquent\Model $user)
 * @method static \BlazingSun\Gdpr\Consent\ConsentState consent()
 * @method static array registrationRules()
 * @method static void recordRegistration(\Illuminate\Database\Eloquent\Model $user, \Illuminate\Http\Request $request)
 * @method static void recordAcceptance(\Illuminate\Database\Eloquent\Model $user, \Illuminate\Http\Request $request, array $documents = ['terms', 'privacy'])
 * @method static bool needsReconsent(?\Illuminate\Database\Eloquent\Model $user)
 *
 * @see GdprManager
 */
class Gdpr extends Facade
{
    protected static function getFacadeAccessor(): string
    {
        return GdprManager::class;
    }
}

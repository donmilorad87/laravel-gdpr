<?php

namespace BlazingSun\Gdpr\Tests\Fixtures;

use Illuminate\Foundation\Auth\User as Authenticatable;

/** A second guard's model (e.g. a separate admins table): not config('gdpr.user_model'). */
class Staff extends Authenticatable
{
    protected $table = 'users';

    protected $guarded = [];
}

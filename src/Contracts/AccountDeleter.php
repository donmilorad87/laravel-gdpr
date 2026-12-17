<?php

namespace BlazingSun\Gdpr\Contracts;

use Illuminate\Database\Eloquent\Model;

/**
 * Last step of Gdpr::erase(), inside its transaction, after every data source. Default: $user->delete().
 * A host whose accounts must stay as anonymised rows (bookings, payments) sets config('gdpr.account_deleter').
 */
interface AccountDeleter
{
    public function delete(Model $user): void;
}

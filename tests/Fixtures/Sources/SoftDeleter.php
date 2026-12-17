<?php

namespace BlazingSun\Gdpr\Tests\Fixtures\Sources;

use BlazingSun\Gdpr\Contracts\AccountDeleter;
use Illuminate\Database\Eloquent\Model;

/** Stands in for a host that anonymises the account instead of deleting the row. */
class SoftDeleter implements AccountDeleter
{
    public function delete(Model $user): void
    {
        $user->forceFill(['email' => 'erased-'.$user->getKey().'@invalid', 'full_name' => null])->save();
    }
}

<?php

namespace BlazingSun\Gdpr\Models;

use BlazingSun\Gdpr\Support\HasGdprTable;
use Illuminate\Database\Eloquent\Model;

/** Audit trail of a request; actor is a user id, "subject" or "system". */
class RequestEvent extends Model
{
    use HasGdprTable;

    public const BASE_TABLE = 'request_events';

    public const UPDATED_AT = null;

    protected $guarded = ['id'];
}

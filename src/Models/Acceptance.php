<?php

namespace BlazingSun\Gdpr\Models;

use BlazingSun\Gdpr\Support\HasGdprTable;
use Illuminate\Database\Eloquent\Model;

/** Acceptance of terms/privacy (and the age declaration) at registration or re-consent. */
class Acceptance extends Model
{
    use HasGdprTable;

    public const BASE_TABLE = 'acceptances';

    public $timestamps = false;

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return ['accepted_at' => 'datetime', 'version' => 'integer', 'user_id' => 'integer'];
    }
}

<?php

namespace BlazingSun\Gdpr\Models;

use BlazingSun\Gdpr\Support\HasGdprTable;
use Illuminate\Database\Eloquent\Model;

/** One consent decision: the Art. 7(1) proof. */
class Consent extends Model
{
    use HasGdprTable;

    public const BASE_TABLE = 'consents';

    public const ACTIONS = ['accept_all', 'reject_all', 'save', 'withdraw', 'gpc'];

    public const UPDATED_AT = null;

    private const ACTION_LABELS = [
        'accept_all' => 'Accepted all', 'reject_all' => 'Rejected all', 'save' => 'Saved choices',
        'withdraw' => 'Withdrew consent', 'gpc' => 'Refused (Global Privacy Control)',
    ];

    protected $guarded = ['id'];

    public static function actionLabel(string $action): string
    {
        return __(self::ACTION_LABELS[$action] ?? $action);
    }

    protected function casts(): array
    {
        return ['services' => 'array', 'categories' => 'array', 'consent_version' => 'integer', 'policy_version' => 'integer', 'user_id' => 'integer'];
    }
}

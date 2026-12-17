<?php

namespace BlazingSun\Gdpr\Models;

use BlazingSun\Gdpr\Support\HasGdprTable;
use Illuminate\Database\Eloquent\Model;

/** Art. 30 record of processing activities. */
class ProcessingActivity extends Model
{
    use HasGdprTable;

    public const BASE_TABLE = 'processing_activities';

    public const LEGAL_BASES = ['consent', 'contract', 'legal_obligation', 'vital_interests', 'public_task', 'legitimate_interests'];

    public const ROLES = ['controller', 'processor'];

    public const FIELDS = [
        'name', 'purpose', 'legal_basis', 'legitimate_interest', 'data_subjects', 'data_categories', 'special_categories',
        'special_categories_note', 'recipients', 'third_country_transfers', 'transfer_safeguards', 'retention', 'security_measures', 'role',
    ];

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return ['special_categories' => 'boolean'];
    }
}

<?php

namespace BlazingSun\Gdpr\Models;

use BlazingSun\Gdpr\Support\HasGdprTable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Carbon;

/** A data-subject request (Art. 12, 15–22). */
class DataRequest extends Model
{
    use HasGdprTable;

    public const BASE_TABLE = 'requests';

    public const TYPES = ['access', 'portability', 'rectification', 'erasure', 'restriction', 'objection', 'other'];

    /** Types a signed-in user files as a request; export and erasure are self-service. */
    public const USER_TYPES = ['rectification', 'restriction', 'objection', 'other'];

    public const STATUSES = ['unverified', 'received', 'in_progress', 'extended', 'completed', 'rejected'];

    public const OPEN_STATUSES = ['received', 'in_progress', 'extended'];

    private const TYPE_LABELS = [
        'access' => 'Access to my data', 'portability' => 'A copy of my data to take elsewhere', 'rectification' => 'Correct my data',
        'erasure' => 'Delete my data', 'restriction' => 'Restrict processing', 'objection' => 'Object to processing', 'other' => 'Something else',
    ];

    private const STATUS_LABELS = [
        'unverified' => 'Not confirmed', 'received' => 'Received', 'in_progress' => 'In progress',
        'extended' => 'Extended', 'completed' => 'Completed', 'rejected' => 'Rejected',
    ];

    protected $guarded = ['id'];

    public static function typeLabel(string $type): string
    {
        return __(self::TYPE_LABELS[$type] ?? $type);
    }

    public static function statusLabel(string $status): string
    {
        return __(self::STATUS_LABELS[$status] ?? $status);
    }

    protected $hidden = ['verify_token_hash'];

    protected function casts(): array
    {
        return [
            'verified_at' => 'datetime', 'received_at' => 'datetime', 'due_at' => 'datetime',
            'extended_until' => 'datetime', 'completed_at' => 'datetime', 'user_id' => 'integer', 'handled_by' => 'integer',
        ];
    }

    public function events(): HasMany
    {
        return $this->hasMany(RequestEvent::class, 'request_id');
    }

    public function deadline(): ?Carbon
    {
        return $this->extended_until ?? $this->due_at;
    }

    public function isOpen(): bool
    {
        return in_array($this->status, self::OPEN_STATUSES, true);
    }

    public function isOverdue(): bool
    {
        return $this->isOpen() && $this->deadline() !== null && $this->deadline()->isPast();
    }

    public function scopeOpen(Builder $query): Builder
    {
        return $query->whereIn('status', self::OPEN_STATUSES);
    }

    public function scopeOverdue(Builder $query): Builder
    {
        return $query->open()->whereRaw('COALESCE(extended_until, due_at) < ?', [now()]);
    }

    public function scopeDueWithin(Builder $query, int $days): Builder
    {
        return $query->open()->whereRaw('COALESCE(extended_until, due_at) BETWEEN ? AND ?', [now(), now()->addDays($days)]);
    }
}

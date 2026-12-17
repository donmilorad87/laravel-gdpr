<?php

namespace BlazingSun\Gdpr\Models;

use BlazingSun\Gdpr\Support\HasGdprTable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Str;

/** Art. 33/34 breach log. The authority deadline is always detected_at + 72 h. */
class Breach extends Model
{
    use HasGdprTable;

    public const BASE_TABLE = 'breaches';

    public const RISKS = ['none', 'low', 'risk', 'high'];

    public const STATUSES = ['open', 'contained', 'closed'];

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return [
            'detected_at' => 'datetime', 'occurred_at' => 'datetime', 'authority_deadline' => 'datetime',
            'authority_notified_at' => 'datetime', 'subjects_notified_at' => 'datetime',
            'subjects_count' => 'integer', 'records_count' => 'integer', 'created_by' => 'integer',
        ];
    }

    protected static function booted(): void
    {
        static::saving(function (Breach $breach) {
            $breach->uuid ??= (string) Str::uuid();
            $breach->authority_deadline = $breach->detected_at?->copy()->addHours((int) config('gdpr.deadlines.breach_hours', 72));
        });
    }

    /** Still inside the 72-hour window and the authority not yet notified. */
    public function insideWindow(): bool
    {
        return $this->authority_notified_at === null && $this->authority_deadline !== null && $this->authority_deadline->isFuture();
    }

    public function hoursLeft(): ?int
    {
        return $this->authority_deadline === null ? null : (int) ceil(now()->diffInMinutes($this->authority_deadline, false) / 60);
    }

    public function scopeAwaitingAuthority(Builder $query): Builder
    {
        return $query->where('status', '!=', 'closed')->where('risk', '!=', 'none')->whereNull('authority_notified_at');
    }
}

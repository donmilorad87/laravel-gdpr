<?php

namespace BlazingSun\Gdpr\Models;

use BlazingSun\Gdpr\Settings;
use BlazingSun\Gdpr\Support\HasGdprTable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\DB;

/** Versioned privacy policy, terms and cookie policy. */
class Policy extends Model
{
    use HasGdprTable;

    public const BASE_TABLE = 'policies';

    public const DOCUMENTS = ['privacy', 'terms', 'cookies'];

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return ['published_at' => 'datetime', 'requires_reconsent' => 'boolean', 'version' => 'integer'];
    }

    /** Publishes the next version of a document; a version that requires re-consent also asks every visitor again. */
    public static function publish(array $attributes): self
    {
        $policy = DB::transaction(function () use ($attributes) {
            $version = (int) static::where('document', $attributes['document'])->lockForUpdate()->max('version') + 1;

            return static::create($attributes + ['version' => $version, 'published_at' => now()]);
        });
        if ($policy->requires_reconsent) {
            app(Settings::class)->bumpConsentVersion();
        }

        return $policy;
    }

    /** The admin's URL, else the package's public page showing the stored text. */
    public function publicUrl(): string
    {
        return $this->url ?: route('gdpr.policy.show', $this->document);
    }

    public static function current(string $document): ?self
    {
        return static::where('document', $document)->orderByDesc('version')->first();
    }

    /** The oldest version a user must have accepted: the latest one that required re-consent, else version 1. */
    public static function requiredVersion(string $document): ?int
    {
        if (! static::where('document', $document)->exists()) {
            return null;
        }

        return (int) (static::where('document', $document)->where('requires_reconsent', true)->max('version') ?? 1);
    }
}

<?php

namespace BlazingSun\Gdpr\Consent;

use Illuminate\Support\Str;
use RuntimeException;

/**
 * Server-issued, HMAC-signed consent ids (spec §3.4).
 * Cookie: v{version}~{uuid}~{unix}~{service.service…}~{signature}; signature = HMAC-SHA256(secret, uuid|version|unix|sorted services)[0..32].
 */
class ConsentSigner
{
    private const COOKIE_PATTERN = '/^v(\d{1,9})~([0-9a-f-]{36})~(\d{1,12})~([a-z0-9_.-]{0,4000})~([a-f0-9]{32})$/';

    public function __construct(private readonly string $appKey) {}

    /** Derived from APP_KEY so the key itself never signs anything outside Laravel's encrypter. */
    public function secret(): string
    {
        $key = str_starts_with($this->appKey, 'base64:') ? base64_decode(substr($this->appKey, 7)) : $this->appKey;
        if ($key === '' || $key === false) {
            // Signing with an empty key would let anyone forge consent cookies.
            throw new RuntimeException('GDPR consent signing needs APP_KEY: run php artisan key:generate.');
        }

        return hash_hmac('sha256', 'blazingsun-gdpr-consent-v1', $key);
    }

    public function sign(string $uuid, int $version, array $services, int $issuedAt): string
    {
        sort($services);

        return substr(hash_hmac('sha256', $uuid.'|'.$version.'|'.$issuedAt.'|'.implode('.', $services), $this->secret()), 0, 32);
    }

    public function cookieValue(string $uuid, int $version, array $services, int $issuedAt): string
    {
        sort($services);

        return implode('~', ['v'.$version, $uuid, $issuedAt, implode('.', $services), $this->sign($uuid, $version, $services, $issuedAt)]);
    }

    /** @return array{consent_id:string, services:list<string>, issued_at:int}|null Null unless signed, current and at most $maxAgeDays old. */
    public function verify(?string $cookie, int $currentVersion, int $maxAgeDays): ?array
    {
        if ($cookie === null || preg_match(self::COOKIE_PATTERN, $cookie, $m) !== 1 || (int) $m[1] !== $currentVersion || ! Str::isUuid($m[2])) {
            return null;
        }
        $services = $m[4] === '' ? [] : explode('.', $m[4]);
        $issuedAt = (int) $m[3];
        if (! hash_equals($this->sign($m[2], $currentVersion, $services, $issuedAt), $m[5])
            || $issuedAt < time() - $maxAgeDays * 86400 || $issuedAt > time() + 300) {
            return null;
        }

        return ['consent_id' => $m[2], 'services' => $services, 'issued_at' => $issuedAt];
    }
}

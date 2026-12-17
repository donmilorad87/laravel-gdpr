<?php

namespace BlazingSun\Gdpr\Http\Controllers;

use BlazingSun\Gdpr\Consent\Catalog;
use BlazingSun\Gdpr\Consent\ConsentSigner;
use BlazingSun\Gdpr\Models\Consent;
use BlazingSun\Gdpr\Models\Policy;
use BlazingSun\Gdpr\Settings;
use BlazingSun\Gdpr\Support\Ip;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;

/** Logs one consent decision and issues the signed consent id (spec §3.4). */
class ConsentController
{
    private const MAX_BODY_BYTES = 4096;

    public function __invoke(Request $request, Catalog $catalog, ConsentSigner $signer, Settings $settings): JsonResponse
    {
        if (strlen((string) $request->getContent()) > self::MAX_BODY_BYTES) {
            return response()->json(['message' => 'Payload too large.'], 413);
        }
        $version = $settings->banner()['consent_version'];
        $data = $request->validate([
            'action' => ['required', Rule::in(Consent::ACTIONS)],
            'services' => ['present', 'array', 'max:'.(Catalog::MAX_SERVICES + 10)],
            'services.*' => ['string', Rule::in(array_keys($catalog->services()))],
            'consent_version' => ['required', 'integer', Rule::in([$version])],
            'banner_hash' => ['nullable', 'string', 'regex:/^[a-f0-9]{64}$/'],
            'page' => ['nullable', 'string', 'max:2048'],
        ]);

        $services = match ($data['action']) {
            'accept_all' => array_keys($catalog->services()),
            'reject_all', 'gpc' => [],
            default => $data['services'],
        };
        $services = $catalog->normalise($services);
        $consent = Consent::create([
            'consent_id' => (string) Str::uuid(),
            'user_id' => $request->user()?->getAuthIdentifier(),
            'action' => $data['action'],
            'services' => $services,
            'categories' => $catalog->categoriesFor($services),
            'consent_version' => $version,
            'policy_version' => Policy::current('privacy')?->version,
            'banner_hash' => $data['banner_hash'] ?? null,
            'locale' => Str::limit(app()->getLocale(), 12, ''),
            'page' => $this->pathOnly($data['page'] ?? null),
            'ip' => Ip::anonymise($request->ip()),
            'user_agent' => Str::limit((string) $request->userAgent(), 255, ''),
        ]);

        $issuedAt = $consent->created_at->getTimestamp();

        return response()->json([
            'consent_id' => $consent->consent_id,
            'signature' => $signer->sign($consent->consent_id, $version, $services, $issuedAt),
            'services' => $services,
            'categories' => $consent->categories,
            'consent_version' => $version,
            'issued_at' => $issuedAt,
        ]);
    }

    /** Path only: a query string can carry personal data. */
    private function pathOnly(?string $page): ?string
    {
        $path = $page === null ? null : parse_url($page, PHP_URL_PATH);

        return is_string($path) && $path !== '' ? Str::limit($path, 255, '') : null;
    }
}

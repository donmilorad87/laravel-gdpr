<?php

namespace BlazingSun\Gdpr\Consent;

use BlazingSun\Gdpr\Settings;
use Illuminate\Http\Request;

/** The visitor's consent as the server sees it: only a signed, current cookie counts (spec §3.4 step 4). */
class ConsentState
{
    private ?array $services = null;

    private bool $implied = false;

    public function __construct(
        private readonly Catalog $catalog,
        private readonly ConsentSigner $signer,
        private readonly Settings $settings,
    ) {}

    public static function forRequest(Request $request): self
    {
        $state = app(self::class)->fromCookie($request->cookies->get(config('gdpr.cookie_name', 'gdpr_consent')));
        $banner = $state->settings->banner();
        // Opt-out law: allowed until refused, unless the browser sends Global Privacy Control.
        $state->implied = ! $state->decided() && $banner['mode'] === 'optout'
            && ! ($banner['respect_gpc'] && $request->headers->get('Sec-GPC') === '1');

        return $state;
    }

    public function fromCookie(?string $cookie): self
    {
        $state = clone $this;
        $banner = $this->settings->banner();
        $verified = $this->signer->verify($cookie, $banner['consent_version'], $banner['cookie_days']);
        $state->services = $verified === null ? null : $this->catalog->normalise($verified['services']);

        return $state;
    }

    public function decided(): bool
    {
        return $this->services !== null;
    }

    public function services(): array
    {
        if ($this->implied) {
            return array_keys($this->catalog->services());
        }

        return $this->services ?? $this->catalog->necessaryServices();
    }

    public function categories(): array
    {
        return $this->catalog->categoriesFor($this->services());
    }

    public function has(string $key): bool
    {
        return $this->catalog->allows($this->services(), $key);
    }
}

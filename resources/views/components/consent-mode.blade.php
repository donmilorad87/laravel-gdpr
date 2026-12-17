{{-- Google Consent Mode v2 default (spec §3.6). Put <x-gdpr::consent-mode /> first in <head>; the banner prints it otherwise. --}}
@once
@php
    $gdprSettings = app(\BlazingSun\Gdpr\Settings::class)->banner();
@endphp
@if (config('gdpr.enabled') && $gdprSettings['consent_mode'])
@php
    $gdprState = app(\BlazingSun\Gdpr\Consent\Catalog::class)->consentModeState(\BlazingSun\Gdpr\Consent\ConsentState::forRequest(request())->categories());
    $gdprNonce = \Illuminate\Support\Facades\Vite::cspNonce();
@endphp
<script @if ($gdprNonce) nonce="{{ $gdprNonce }}" @endif>window.dataLayer = window.dataLayer || []; window.gtag = window.gtag || function () { window.dataLayer.push(arguments); }; gtag('consent', 'default', {!! json_encode($gdprState + ['wait_for_update' => 500], JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT) !!});</script>
@endif
@endonce

{{--
    Cookie banner, options dialog and re-open button (spec §3.2), the same for every visitor so pages can be cached;
    resources/js/CookieConsent.js decides whether to show it. Place <x-gdpr::banner /> once, at the end of <body>.
--}}
@if (config('gdpr.enabled'))
@php
    $gdprSettings = app(\BlazingSun\Gdpr\Settings::class);
    $gdprBanner = $gdprSettings->banner();
    $gdprCatalog = app(\BlazingSun\Gdpr\Consent\Catalog::class);
    $gdprCategories = $gdprCatalog->categories();
    $gdprPolicy = \BlazingSun\Gdpr\Models\Policy::current('privacy');
    // Opt-out laws (CCPA / CPRA) require this wording for the refusal.
    $gdprReject = $gdprBanner['mode'] === 'optout' ? __('Do not sell or share my personal information') : __('Reject all');
    $gdprUser = auth()->user();
@endphp
<x-gdpr::consent-mode />
<div id="gdpr-consent" class="gdpr-consent gdpr-consent--{{ $gdprBanner['position'] }}" data-gdpr-root
    data-version="{{ $gdprBanner['consent_version'] }}"
    data-days="{{ $gdprBanner['cookie_days'] }}"
    data-mode="{{ $gdprBanner['mode'] }}"
    data-gpc="{{ $gdprBanner['respect_gpc'] ? '1' : '0' }}"
    data-consent-mode="{{ $gdprBanner['consent_mode'] ? '1' : '0' }}"
    data-cookie="{{ config('gdpr.cookie_name') }}"
    data-endpoint="{{ route('gdpr.consent') }}"
    data-hash="{{ $gdprCatalog->bannerHash() }}"
    data-embed-text="{{ __('Show this content. It comes from another site, which may set cookies.') }}"
    data-embed-allow="{{ __('Allow :service') }}">

    <button type="button" class="gdpr-fab" data-gdpr-consent-open hidden aria-label="{{ __('Cookie settings') }}" title="{{ __('Cookie settings') }}">
        <svg width="22" height="22" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true" focusable="false"><path d="M12 2a10 10 0 1 0 10 10 4 4 0 0 1-5-5 4 4 0 0 1-5-5"/><path d="M8.5 8.5v.01M16 15.5v.01M12 12v.01M11 17v.01M7 14v.01"/></svg>
    </button>

    <section class="gdpr-consent__bar" data-gdpr-banner aria-label="{{ __('Cookie notice') }}" hidden>
        <p class="gdpr-consent__text">
            {{ $gdprCatalog->bannerText() }}
            @if ($gdprPolicy)
                <a class="gdpr-consent__link" href="{{ $gdprPolicy->publicUrl() }}">{{ __('Privacy policy') }}</a>
            @endif
        </p>
        <p class="gdpr-consent__error" data-gdpr-error role="alert" hidden>{{ __('Your choice could not be saved. Please try again.') }}</p>
        <div class="gdpr-consent__actions">
            <button type="button" class="gdpr-btn gdpr-btn--outline" data-gdpr-consent-open>{{ __('Options') }}</button>
            <button type="button" class="gdpr-btn gdpr-btn--outline" data-gdpr-action="reject_all">{{ $gdprReject }}</button>
            <button type="button" class="gdpr-btn gdpr-btn--outline" data-gdpr-action="accept_all">{{ __('Accept all') }}</button>
        </div>
    </section>

    <dialog class="gdpr-dialog" data-gdpr-dialog aria-labelledby="gdpr-dialog-title">
        <div class="gdpr-dialog__panel" data-gdpr-panel="">
            <header class="gdpr-dialog__header">
                <h2 class="gdpr-dialog__title" id="gdpr-dialog-title" tabindex="-1">{{ __('Cookie options') }}</h2>
                <button type="button" class="gdpr-dialog__close" data-gdpr-action="close" aria-label="{{ __('Close') }}">&times;</button>
            </header>
            <p class="gdpr-dialog__intro">{{ __('Choose which cookies and scripts you allow. You can change this at any time.') }}</p>
            <ul class="gdpr-dialog__list">
                @foreach ($gdprCategories as $gdprKey => $gdprCategory)
                    @php $gdprLocked = $gdprKey === 'necessary'; @endphp
                    <li class="gdpr-dialog__row">
                        <label class="gdpr-dialog__label" for="gdpr-cat-{{ $gdprKey }}">
                            {{ __($gdprCategory['label']) }}
                            <small class="gdpr-dialog__desc">{{ trans_choice(':count service|:count services', count($gdprCategory['services'])) }}</small>
                        </label>
                        <button type="button" class="gdpr-dialog__help" data-gdpr-show="{{ $gdprKey }}" aria-label="{{ __('About :category', ['category' => __($gdprCategory['label'])]) }}">
                            <svg width="20" height="20" viewBox="0 0 20 20" fill="currentColor" aria-hidden="true" focusable="false"><path fill-rule="evenodd" clip-rule="evenodd" d="M1.667 10a8.333 8.333 0 1 0 16.666 0 8.333 8.333 0 0 0-16.666 0Zm15.151 0a6.818 6.818 0 1 1-13.636 0 6.818 6.818 0 0 1 13.636 0ZM10 13.787a.758.758 0 1 0 0-1.515.758.758 0 0 0 0 1.515Zm-.758-2.272h1.516c0-.604.095-.715.717-1.027 1.082-.54 1.555-1.093 1.555-2.382 0-1.65-1.3-2.651-3.03-2.651a3.03 3.03 0 0 0-3.03 3.03h1.515c0-.837.678-1.515 1.515-1.515.968 0 1.515.421 1.515 1.136 0 .605-.095.716-.718 1.027-1.082.541-1.555 1.093-1.555 2.382Z"/></svg>
                        </button>
                        <input type="checkbox" class="gdpr-switch" role="switch" id="gdpr-cat-{{ $gdprKey }}" data-gdpr-category="{{ $gdprKey }}" @if ($gdprLocked) checked disabled @endif>
                    </li>
                @endforeach
            </ul>
            <p class="gdpr-consent__error" data-gdpr-error role="alert" hidden>{{ __('Your choice could not be saved. Please try again.') }}</p>
            <footer class="gdpr-dialog__footer">
                <button type="button" class="gdpr-btn gdpr-btn--outline" data-gdpr-action="reject_all">{{ $gdprReject }}</button>
                <button type="button" class="gdpr-btn gdpr-btn--outline" data-gdpr-action="accept_all">{{ __('Accept all') }}</button>
                <button type="button" class="gdpr-btn" data-gdpr-action="save">{{ __('Save choices') }}</button>
            </footer>
        </div>

        @foreach ($gdprCategories as $gdprKey => $gdprCategory)
            @php $gdprLocked = $gdprKey === 'necessary'; @endphp
            <section class="gdpr-dialog__panel" data-gdpr-panel="{{ $gdprKey }}" hidden>
                <header class="gdpr-dialog__header">
                    <h3 class="gdpr-dialog__title" tabindex="-1">{{ __($gdprCategory['label']) }}</h3>
                </header>
                <p class="gdpr-dialog__intro">{{ __($gdprCategory['description']) }}</p>
                <ul class="gdpr-dialog__list">
                    @forelse ($gdprCategory['services'] as $gdprService)
                        <li class="gdpr-dialog__row">
                            <label class="gdpr-dialog__label" for="gdpr-svc-{{ $gdprService['key'] }}">
                                {{ __($gdprService['name']) }}
                                @if ($gdprService['purpose'] !== '')
                                    <small class="gdpr-dialog__desc">{{ __($gdprService['purpose']) }}</small>
                                @endif
                            </label>
                            <input type="checkbox" class="gdpr-switch" role="switch" id="gdpr-svc-{{ $gdprService['key'] }}"
                                data-gdpr-service="{{ $gdprService['key'] }}" data-gdpr-parent="{{ $gdprKey }}" @if ($gdprLocked) checked disabled @endif>
                        </li>
                    @empty
                        <li class="gdpr-dialog__row gdpr-dialog__row--empty">{{ __('Nothing in this category is in use right now.') }}</li>
                    @endforelse
                </ul>
                <footer class="gdpr-dialog__footer">
                    <button type="button" class="gdpr-btn" data-gdpr-action="back">{{ __('Back') }}</button>
                </footer>
            </section>
        @endforeach
    </dialog>

    <script type="application/json" id="gdpr-catalog">{!! json_encode($gdprCatalog->forBrowser(), JSON_HEX_TAG | JSON_HEX_AMP | JSON_UNESCAPED_UNICODE) !!}</script>

    @foreach ($gdprCatalog->services() as $gdprService)
        @if (trim($gdprService['script']) !== '')
            {{-- HTML saved by an administrator with the "scripts" gate; inert until the service is allowed. --}}
            @if ($gdprService['category'] === 'necessary')
                {!! $gdprService['script'] !!}
            @else
<template data-gdpr-consent="{{ $gdprService['key'] }}">{!! $gdprService['script'] !!}</template>
            @endif
        @endif
    @endforeach
</div>

@if ($gdprUser && app(\BlazingSun\Gdpr\GdprManager::class)->needsReconsent($gdprUser))
    @php
        $gdprTerms = \BlazingSun\Gdpr\Models\Policy::current('terms');
    @endphp
    <dialog class="gdpr-dialog gdpr-reconsent" data-gdpr-reconsent aria-labelledby="gdpr-reconsent-title" open>
        <form method="POST" action="{{ route('gdpr.privacy.reconsent') }}" class="gdpr-dialog__panel">
            @csrf
            <h2 class="gdpr-dialog__title" id="gdpr-reconsent-title">{{ __('Our terms have changed') }}</h2>
            <p class="gdpr-dialog__intro">{{ __('Please read the updated documents. To keep using your account, accept them.') }}</p>
            <ul class="gdpr-reconsent__links">
                @foreach (array_filter([$gdprPolicy, $gdprTerms]) as $gdprDoc)
                    <li>
                        <a href="{{ $gdprDoc->publicUrl() }}" target="_blank" rel="noopener">{{ $gdprDoc->title }} (v{{ $gdprDoc->version }})</a>
                        @if ($gdprDoc->summary_of_changes)
                            <span class="gdpr-dialog__desc">{{ $gdprDoc->summary_of_changes }}</span>
                        @endif
                    </li>
                @endforeach
            </ul>
            <label class="gdpr-check">
                <input type="checkbox" name="accept" value="1" required>
                <span>{{ __('I have read and accept the updated documents.') }}</span>
            </label>
            <footer class="gdpr-dialog__footer">
                <a class="gdpr-btn gdpr-btn--outline" href="{{ route('gdpr.privacy.index') }}#delete">{{ __('Delete my account instead') }}</a>
                <button type="submit" class="gdpr-btn">{{ __('Accept') }}</button>
            </footer>
        </form>
    </dialog>
@endif
@endif

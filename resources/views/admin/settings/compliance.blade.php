@extends(config('gdpr.layout.view'))
@section(config('gdpr.layout.title_section'), __('Compliance'))
@section(config('gdpr.layout.section'))
<div class="gdpr-admin">
    <h2 class="gdpr-page__title">{{ __('Compliance') }}</h2>
    @include('gdpr::admin._nav')
    <form method="POST" action="{{ route('gdpr.admin.settings.update', 'compliance') }}" class="gdpr-form">
        @csrf
        @method('PUT')
        <div class="gdpr-field">
            <label for="gdpr-mode">{{ __('Consent law') }}</label>
            <select id="gdpr-mode" name="mode">
                <option value="optin" @selected(old('mode', $banner['mode']) === 'optin')>{{ __('Opt-in: nothing optional until allowed (GDPR, ePrivacy)') }}</option>
                <option value="optout" @selected(old('mode', $banner['mode']) === 'optout')>{{ __('Opt-out: allowed until refused (CCPA / CPRA)') }}</option>
            </select>
        </div>
        @foreach (['respect_gpc' => __('Treat Global Privacy Control as a refusal'), 'consent_mode' => __('Google Consent Mode v2 signals'), 'block_external' => __('Hold back every script and frame from other sites, not only listed services')] as $gdprFlag => $gdprLabel)
            <div class="gdpr-check">
                <input type="hidden" name="{{ $gdprFlag }}" value="0">
                <input type="checkbox" id="gdpr-{{ $gdprFlag }}" name="{{ $gdprFlag }}" value="1" @checked(old($gdprFlag, $banner[$gdprFlag]))>
                <label for="gdpr-{{ $gdprFlag }}">{{ $gdprLabel }}</label>
            </div>
        @endforeach
        <div class="gdpr-field">
            <label for="gdpr-days">{{ __('Keep the consent cookie for (days, 1–395)') }}</label>
            <input id="gdpr-days" name="cookie_days" type="number" min="1" max="395" value="{{ old('cookie_days', $banner['cookie_days']) }}" required>
        </div>
        <div class="gdpr-field">
            <label for="gdpr-age">{{ __('Minimum age to register (Art. 8)') }}</label>
            <input id="gdpr-age" name="minimum_age" type="number" min="13" max="21" value="{{ old('minimum_age', $retention['minimum_age']) }}" required>
        </div>
        <div class="gdpr-check">
            <input type="checkbox" id="gdpr-reconsent" name="reconsent" value="1">
            <label for="gdpr-reconsent">{{ __('Ask every visitor again (current version: :version)', ['version' => $banner['consent_version']]) }}</label>
        </div>
        <button type="submit" class="gdpr-btn">{{ __('Save') }}</button>
    </form>
</div>
@endsection

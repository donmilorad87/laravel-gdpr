@extends(config('gdpr.layout.view'))
@section(config('gdpr.layout.title_section'), __('Contacts'))
@section(config('gdpr.layout.section'))
@php
    $gdprGroups = [
        __('Controller') => ['controller_name' => [__('Name'), 'text'], 'controller_address' => [__('Address'), 'text'], 'controller_email' => [__('E-mail'), 'email'], 'controller_phone' => [__('Phone'), 'tel']],
        __('Data protection officer (Art. 37–39)') => ['dpo_name' => [__('Name'), 'text'], 'dpo_email' => [__('E-mail'), 'email'], 'dpo_phone' => [__('Phone'), 'tel']],
        __('Supervisory authority') => ['authority_name' => [__('Name'), 'text'], 'authority_url' => [__('Website'), 'url']],
        __('Notifications') => ['notification_emails' => [__('E-mail addresses for new requests, deadlines and breaches (comma separated)'), 'text']],
    ];
@endphp
<div class="gdpr-admin">
    <h2 class="gdpr-page__title">{{ __('Contacts') }}</h2>
    @include('gdpr::admin._nav')
    <form method="POST" action="{{ route('gdpr.admin.settings.update', 'contacts') }}" class="gdpr-form">
        @csrf
        @method('PUT')
        @foreach ($gdprGroups as $gdprLegend => $gdprFields)
            <fieldset class="gdpr-rows">
                <legend>{{ $gdprLegend }}</legend>
                @foreach ($gdprFields as $gdprName => [$gdprLabel, $gdprType])
                    <div class="gdpr-field">
                        <label for="gdpr-{{ $gdprName }}">{{ $gdprLabel }}</label>
                        <input id="gdpr-{{ $gdprName }}" name="{{ $gdprName }}" type="{{ $gdprType }}" value="{{ old($gdprName, $contacts[$gdprName] ?? '') }}" maxlength="1000">
                    </div>
                @endforeach
            </fieldset>
        @endforeach
        <button type="submit" class="gdpr-btn">{{ __('Save') }}</button>
    </form>
</div>
@endsection

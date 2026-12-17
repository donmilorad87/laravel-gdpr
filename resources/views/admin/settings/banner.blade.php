@extends(config('gdpr.layout.view'))
@section(config('gdpr.layout.title_section'), __('Cookie banner'))
@section(config('gdpr.layout.section'))
@php
    $gdprCategories = old('categories', $banner['categories']);
    $gdprServices = old('services', $banner['services']);
    $gdprServiceFields = ['provider' => __('Provider'), 'purpose' => __('Purpose'), 'duration' => __('Kept for'), 'cookies' => __('Cookies (names, prefix* wildcards, comma separated)'), 'block' => __('Block URLs containing (comma separated)')];
@endphp
<div class="gdpr-admin">
    <h2 class="gdpr-page__title">{{ __('Cookie banner') }}</h2>
    @include('gdpr::admin._nav')

    <form method="POST" action="{{ route('gdpr.admin.settings.update', 'banner') }}" class="gdpr-form" data-gdpr-rows-form>
        @csrf
        @method('PUT')
        <div class="gdpr-field">
            <label for="gdpr-text">{{ __('Banner text') }}</label>
            <textarea id="gdpr-text" name="text" rows="3" maxlength="1000" placeholder="{{ __('We use cookies to make this site work and, with your permission, to remember your preferences and measure how the site is used.') }}">{{ old('text', $banner['text']) }}</textarea>
        </div>
        <div class="gdpr-field">
            <label for="gdpr-position">{{ __('Position') }}</label>
            <select id="gdpr-position" name="position">
                @foreach (['bottom' => __('Bar at the bottom'), 'center' => __('Box in the centre'), 'corner' => __('Box in the corner')] as $gdprValue => $gdprLabel)
                    <option value="{{ $gdprValue }}" @selected(old('position', $banner['position']) === $gdprValue)>{{ $gdprLabel }}</option>
                @endforeach
            </select>
        </div>

        <fieldset class="gdpr-rows" data-gdpr-rows="categories">
            <legend>{{ __('Categories') }} <small>({{ __('max :count', ['count' => \BlazingSun\Gdpr\Consent\Catalog::MAX_CATEGORIES]) }})</small></legend>
            <p class="gdpr-muted">{{ __('Changing categories or services asks every visitor again.') }} {{ __('Clear a key to remove a row.') }}</p>
            @foreach (array_values($gdprCategories) as $gdprI => $gdprCategory)
                @include('gdpr::admin.settings._category', ['i' => $gdprI, 'row' => $gdprCategory])
            @endforeach
            <template data-gdpr-row-template>@include('gdpr::admin.settings._category', ['i' => '__INDEX__', 'row' => []])</template>
            <button type="button" class="gdpr-btn gdpr-btn--outline" data-gdpr-add-row>{{ __('Add a category') }}</button>
        </fieldset>

        <fieldset class="gdpr-rows" data-gdpr-rows="services">
            <legend>{{ __('Services') }} <small>({{ __('max :count', ['count' => \BlazingSun\Gdpr\Consent\Catalog::MAX_SERVICES]) }})</small></legend>
            <p class="gdpr-muted">{{ __('Built in (always listed):') }} {{ implode(', ', array_map(fn ($service) => __($service['name']), $builtinServices)) }}</p>
            @foreach (array_values($gdprServices) as $gdprI => $gdprService)
                @include('gdpr::admin.settings._service', ['i' => $gdprI, 'row' => $gdprService])
            @endforeach
            @include('gdpr::admin.settings._service', ['i' => count($gdprServices), 'row' => []])
            <template data-gdpr-row-template>@include('gdpr::admin.settings._service', ['i' => '__INDEX__', 'row' => []])</template>
            <button type="button" class="gdpr-btn gdpr-btn--outline" data-gdpr-add-row>{{ __('Add a service') }}</button>
        </fieldset>

        <button type="submit" class="gdpr-btn">{{ __('Save') }}</button>
        <button type="button" class="gdpr-btn gdpr-btn--outline" data-gdpr-consent-open>{{ __('Preview the dialog') }}</button>
    </form>
</div>
@endsection

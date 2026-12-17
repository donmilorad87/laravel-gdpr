@extends(config('gdpr.layout.view'))
@section(config('gdpr.layout.title_section'), __('Processing activity'))
@section(config('gdpr.layout.section'))
@php
    $gdprTexts = [
        'purpose' => __('Purpose'), 'legitimate_interest' => __('Legitimate interest (when that is the legal basis)'),
        'data_subjects' => __('Data subjects'), 'data_categories' => __('Categories of personal data'),
        'special_categories_note' => __('Special categories: details'), 'recipients' => __('Recipients'),
        'third_country_transfers' => __('Transfers outside the EU/EEA'), 'transfer_safeguards' => __('Transfer safeguards'),
        'retention' => __('Kept for'), 'security_measures' => __('Security measures'),
    ];
@endphp
<div class="gdpr-admin">
    <h2 class="gdpr-page__title">{{ __('Processing activity') }}</h2>
    @include('gdpr::admin._nav')
    <form method="POST" action="{{ $item->exists ? route('gdpr.admin.processing.update', $item) : route('gdpr.admin.processing.store') }}" class="gdpr-form">
        @csrf
        @if ($item->exists) @method('PUT') @endif
        <div class="gdpr-field"><label for="gdpr-name">{{ __('Name') }}</label><input id="gdpr-name" name="name" value="{{ old('name', $item->name) }}" required maxlength="255"></div>
        <div class="gdpr-field"><label for="gdpr-basis">{{ __('Legal basis (Art. 6)') }}</label>
            <select id="gdpr-basis" name="legal_basis">
                @foreach (\BlazingSun\Gdpr\Models\ProcessingActivity::LEGAL_BASES as $gdprBasis)
                    <option value="{{ $gdprBasis }}" @selected(old('legal_basis', $item->legal_basis) === $gdprBasis)>{{ __(\Illuminate\Support\Str::headline($gdprBasis)) }}</option>
                @endforeach
            </select></div>
        <div class="gdpr-field"><label for="gdpr-role">{{ __('Role') }}</label>
            <select id="gdpr-role" name="role">
                @foreach (\BlazingSun\Gdpr\Models\ProcessingActivity::ROLES as $gdprRole)
                    <option value="{{ $gdprRole }}" @selected(old('role', $item->role) === $gdprRole)>{{ __(ucfirst($gdprRole)) }}</option>
                @endforeach
            </select></div>
        <div class="gdpr-check"><input type="checkbox" id="gdpr-special" name="special_categories" value="1" @checked(old('special_categories', $item->special_categories))>
            <label for="gdpr-special">{{ __('Includes special categories of data (Art. 9)') }}</label></div>
        @foreach ($gdprTexts as $gdprField => $gdprLabel)
            <div class="gdpr-field gdpr-field--wide"><label for="gdpr-{{ $gdprField }}">{{ $gdprLabel }}</label>
                <textarea id="gdpr-{{ $gdprField }}" name="{{ $gdprField }}" rows="2" maxlength="5000" @if ($gdprField === 'purpose') required @endif>{{ old($gdprField, $item->{$gdprField}) }}</textarea></div>
        @endforeach
        <button type="submit" class="gdpr-btn">{{ __('Save') }}</button>
    </form>
</div>
@endsection

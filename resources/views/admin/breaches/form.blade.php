@extends(config('gdpr.layout.view'))
@section(config('gdpr.layout.title_section'), __('Breach'))
@section(config('gdpr.layout.section'))
@php
    $gdprDate = fn ($field) => old($field, $item->{$field}?->format('Y-m-d\TH:i'));
    $gdprTexts = ['description' => __('What happened'), 'data_categories' => __('Categories of data'), 'consequences' => __('Likely consequences'), 'measures' => __('Measures taken or proposed'), 'delay_reason' => __('Reason for the delay (if the authority is notified after 72 hours)')];
@endphp
<div class="gdpr-admin">
    <h2 class="gdpr-page__title">{{ $item->exists ? $item->title : __('Record a breach') }}</h2>
    @include('gdpr::admin._nav')

    @if ($item->exists && $item->authority_deadline)
        <p class="gdpr-notice {{ $item->insideWindow() ? 'gdpr-notice--warning' : '' }}">
            {{ __('Authority deadline (72 h): :date', ['date' => $item->authority_deadline->toDateTimeString()]) }}
            @if ($item->insideWindow()) — <strong data-gdpr-countdown="{{ $item->authority_deadline->toIso8601String() }}">{{ trans_choice(':count hour left|:count hours left', $item->hoursLeft()) }}</strong>@endif
        </p>
    @endif

    <form method="POST" action="{{ $item->exists ? route('gdpr.admin.breaches.update', $item) : route('gdpr.admin.breaches.store') }}" class="gdpr-form">
        @csrf
        @if ($item->exists) @method('PUT') @endif
        <div class="gdpr-field"><label for="gdpr-title">{{ __('Title') }}</label><input id="gdpr-title" name="title" value="{{ old('title', $item->title) }}" required maxlength="255"></div>
        @foreach (['detected_at' => __('Detected at'), 'occurred_at' => __('Occurred at'), 'authority_notified_at' => __('Authority notified at'), 'subjects_notified_at' => __('People affected notified at')] as $gdprField => $gdprLabel)
            <div class="gdpr-field"><label for="gdpr-{{ $gdprField }}">{{ $gdprLabel }}</label>
                <input id="gdpr-{{ $gdprField }}" name="{{ $gdprField }}" type="datetime-local" value="{{ $gdprDate($gdprField) }}" @if ($gdprField === 'detected_at') required @endif></div>
        @endforeach
        <div class="gdpr-field"><label for="gdpr-reference">{{ __('Authority reference') }}</label><input id="gdpr-reference" name="authority_reference" value="{{ old('authority_reference', $item->authority_reference) }}" maxlength="255"></div>
        <div class="gdpr-field"><label for="gdpr-subjects">{{ __('People affected (approx.)') }}</label><input id="gdpr-subjects" name="subjects_count" type="number" min="0" value="{{ old('subjects_count', $item->subjects_count) }}"></div>
        <div class="gdpr-field"><label for="gdpr-records">{{ __('Records affected (approx.)') }}</label><input id="gdpr-records" name="records_count" type="number" min="0" value="{{ old('records_count', $item->records_count) }}"></div>
        <div class="gdpr-field"><label for="gdpr-risk">{{ __('Risk') }}</label>
            <select id="gdpr-risk" name="risk">
                @foreach (['none' => __('No risk'), 'low' => __('Low'), 'risk' => __('Risk'), 'high' => __('High risk')] as $gdprValue => $gdprLabel)
                    <option value="{{ $gdprValue }}" @selected(old('risk', $item->risk) === $gdprValue)>{{ $gdprLabel }}</option>
                @endforeach
            </select></div>
        <div class="gdpr-field"><label for="gdpr-status">{{ __('Status') }}</label>
            <select id="gdpr-status" name="status">
                @foreach (\BlazingSun\Gdpr\Models\Breach::STATUSES as $gdprValue)
                    <option value="{{ $gdprValue }}" @selected(old('status', $item->status) === $gdprValue)>{{ __(ucfirst($gdprValue)) }}</option>
                @endforeach
            </select></div>
        @foreach ($gdprTexts as $gdprField => $gdprLabel)
            <div class="gdpr-field gdpr-field--wide"><label for="gdpr-{{ $gdprField }}">{{ $gdprLabel }}</label>
                <textarea id="gdpr-{{ $gdprField }}" name="{{ $gdprField }}" rows="3" maxlength="10000">{{ old($gdprField, $item->{$gdprField}) }}</textarea></div>
        @endforeach
        <button type="submit" class="gdpr-btn">{{ __('Save') }}</button>
    </form>

    @if ($item->exists)
        <form method="POST" action="{{ route('gdpr.admin.breaches.destroy', $item) }}" data-gdpr-confirm="{{ __('Delete this breach record?') }}">
            @csrf
            @method('DELETE')
            <button type="submit" class="gdpr-btn gdpr-btn--outline">{{ __('Delete') }}</button>
        </form>

        <h3>{{ __('Notify the people affected (Art. 34)') }}</h3>
        <form method="POST" action="{{ route('gdpr.admin.breaches.notify', $item) }}" class="gdpr-form" data-gdpr-confirm="{{ __('Send this e-mail to everyone in the list?') }}">
            @csrf
            <div class="gdpr-field gdpr-field--wide"><label for="gdpr-recipients">{{ __('Recipients: one user id or e-mail address per line') }}</label>
                <textarea id="gdpr-recipients" name="recipients" rows="4" required>{{ old('recipients') }}</textarea></div>
            <div class="gdpr-field gdpr-field--wide"><label for="gdpr-subject">{{ __('E-mail subject') }}</label>
                <input id="gdpr-subject" name="subject" value="{{ old('subject', __('Important: a security incident involving your data')) }}" required maxlength="200"></div>
            <div class="gdpr-field gdpr-field--wide"><label for="gdpr-body">{{ __('Message') }}</label>
                <textarea id="gdpr-body" name="body" rows="8" required maxlength="20000">{{ old('body', __("What happened: …\nWhich of your data was involved: …\nLikely consequences: …\nWhat we have done: …\nWhat you can do: …\nContact: …")) }}</textarea></div>
            <button type="submit" class="gdpr-btn">{{ __('Send') }}</button>
        </form>
    @endif
</div>
@endsection

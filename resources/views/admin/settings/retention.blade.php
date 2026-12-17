@extends(config('gdpr.layout.view'))
@section(config('gdpr.layout.title_section'), __('Retention'))
@section(config('gdpr.layout.section'))
<div class="gdpr-admin">
    <h2 class="gdpr-page__title">{{ __('Retention') }}</h2>
    @include('gdpr::admin._nav')
    <form method="POST" action="{{ route('gdpr.admin.settings.update', 'retention') }}" class="gdpr-form">
        @csrf
        @method('PUT')
        <div class="gdpr-field"><label for="gdpr-consent-months">{{ __('Delete consent records after (months)') }}</label>
            <input id="gdpr-consent-months" name="consent_months" type="number" min="1" max="120" value="{{ old('consent_months', $retention['consent_months']) }}" required></div>
        <div class="gdpr-field"><label for="gdpr-request-months">{{ __('Delete closed requests after (months)') }}</label>
            <input id="gdpr-request-months" name="closed_request_months" type="number" min="1" max="240" value="{{ old('closed_request_months', $retention['closed_request_months']) }}" required></div>
        <div class="gdpr-field"><label for="gdpr-inactive-months">{{ __('Delete accounts inactive for (months, empty = never)') }}</label>
            <input id="gdpr-inactive-months" name="inactive_account_months" type="number" min="1" max="240" value="{{ old('inactive_account_months', $retention['inactive_account_months']) }}"></div>
        <div class="gdpr-field"><label for="gdpr-warning-days">{{ __('Warn by e-mail this many days before') }}</label>
            <input id="gdpr-warning-days" name="inactive_warning_days" type="number" min="1" max="365" value="{{ old('inactive_warning_days', $retention['inactive_warning_days']) }}" required></div>
        <p class="gdpr-muted">{{ __('Unconfirmed guest requests are deleted after 7 days.') }}</p>
        <button type="submit" class="gdpr-btn">{{ __('Save') }}</button>
    </form>

    <h3>{{ __('Last run') }}</h3>
    @if ($lastRun)
        <p>{{ \Illuminate\Support\Carbon::parse($lastRun['at'])->toDateTimeString() }}</p>
        @include('gdpr::admin._summary', ['summary' => $lastRun['summary'] ?? []])
    @else
        <p>{{ __('Never.') }}</p>
    @endif
    <form method="POST" action="{{ route('gdpr.admin.retention.run') }}">
        @csrf
        <button type="submit" class="gdpr-btn gdpr-btn--outline">{{ __('Run now') }}</button>
    </form>
</div>
@endsection

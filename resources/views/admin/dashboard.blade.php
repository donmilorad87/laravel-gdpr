@extends(config('gdpr.layout.view'))
@section(config('gdpr.layout.title_section'), __('GDPR'))
@section(config('gdpr.layout.section'))
<div class="gdpr-admin">
    <h2 class="gdpr-page__title">{{ __('GDPR') }}</h2>
    @include('gdpr::admin._nav')

    <ul class="gdpr-stats">
        <li class="gdpr-stats__item"><a href="{{ route('gdpr.admin.requests.index') }}"><strong class="gdpr-stats__value">{{ $open }}</strong> {{ __('open requests') }}</a></li>
        <li class="gdpr-stats__item @if ($overdue) gdpr-stats__item--alert @endif"><a href="{{ route('gdpr.admin.requests.index', ['overdue' => 1]) }}"><strong class="gdpr-stats__value">{{ $overdue }}</strong> {{ __('overdue') }}</a></li>
        <li class="gdpr-stats__item"><strong class="gdpr-stats__value">{{ $dueSoon }}</strong> {{ __('due in 7 days') }}</li>
        <li class="gdpr-stats__item @if ($breaches->isNotEmpty()) gdpr-stats__item--alert @endif"><a href="{{ route('gdpr.admin.breaches.index') }}"><strong class="gdpr-stats__value">{{ $breaches->count() }}</strong> {{ __('breaches inside the 72-hour window') }}</a></li>
    </ul>

    @if ($breaches->isNotEmpty())
        <h3>{{ __('Breaches to report to the authority') }}</h3>
        <ul>
            @foreach ($breaches as $breach)
                <li><a href="{{ route('gdpr.admin.breaches.edit', $breach) }}">{{ $breach->title }}</a> —
                    <span data-gdpr-countdown="{{ $breach->authority_deadline->toIso8601String() }}">{{ trans_choice(':count hour left|:count hours left', $breach->hoursLeft()) }}</span></li>
            @endforeach
        </ul>
    @endif

    <h3>{{ __('Last retention run') }}</h3>
    @if ($lastRun)
        <p>{{ \Illuminate\Support\Carbon::parse($lastRun['at'])->toDateTimeString() }}</p>
        @include('gdpr::admin._summary', ['summary' => $lastRun['summary'] ?? []])
    @else
        <p class="gdpr-notice gdpr-notice--warning">{{ __('The retention task has not run yet. Check that the scheduler runs (php artisan schedule:run every minute).') }}</p>
    @endif

    <h3>{{ __('Settings check') }}</h3>
    @if ($warnings === [])
        <p class="gdpr-notice gdpr-notice--success">{{ __('No problems found.') }}</p>
    @else
        <ul class="gdpr-notice gdpr-notice--warning">
            @foreach ($warnings as $warning)
                <li>{{ $warning }}</li>
            @endforeach
        </ul>
    @endif
    <p>{{ __('Consent mode: :mode', ['mode' => $mode === 'optin' ? __('opt-in (GDPR)') : __('opt-out')]) }}</p>
</div>
@endsection

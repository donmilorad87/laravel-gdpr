@php
    $gdprNav = [
        'gdpr.admin.dashboard' => [__('Dashboard'), []],
        'gdpr.admin.requests.index' => [__('Requests'), []],
        'gdpr.admin.consents.index' => [__('Consent log'), []],
        'gdpr.admin.settings.edit:banner' => [__('Cookie banner'), ['banner']],
        'gdpr.admin.settings.edit:compliance' => [__('Compliance'), ['compliance']],
        'gdpr.admin.policies.index' => [__('Policies'), []],
        'gdpr.admin.processing.index' => [__('Processing register'), []],
        'gdpr.admin.breaches.index' => [__('Breaches'), []],
        'gdpr.admin.settings.edit:contacts' => [__('Contacts'), ['contacts']],
        'gdpr.admin.settings.edit:retention' => [__('Retention'), ['retention']],
    ];
@endphp
<nav class="gdpr-admin__nav" aria-label="{{ __('GDPR administration') }}">
    <ul class="gdpr-admin__menu">
        @foreach ($gdprNav as $gdprRoute => [$gdprLabel, $gdprParams])
            @php
                $gdprName = explode(':', $gdprRoute)[0];
                $gdprUrl = route($gdprName, $gdprParams);
                $gdprCurrent = request()->url() === $gdprUrl || ($gdprParams === [] && $gdprName !== 'gdpr.admin.dashboard' && request()->routeIs(str_replace('.index', '.*', $gdprName)));
            @endphp
            <li><a class="gdpr-admin__link" href="{{ $gdprUrl }}" @if ($gdprCurrent) aria-current="page" @endif>{{ $gdprLabel }}</a></li>
        @endforeach
    </ul>
</nav>
@include('gdpr::partials.status')

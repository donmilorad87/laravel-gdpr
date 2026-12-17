@extends(config('gdpr.layout.view'))
@section(config('gdpr.layout.title_section'), __('Consent record'))
@section(config('gdpr.layout.section'))
<div class="gdpr-admin">
    <h2 class="gdpr-page__title">{{ __('Consent record') }}</h2>
    @include('gdpr::admin._nav')
    <dl class="gdpr-summary">
        <dt>{{ __('Consent id') }}</dt><dd><code>{{ $item->consent_id }}</code></dd>
        <dt>{{ __('Date') }}</dt><dd>{{ $item->created_at?->toIso8601String() }}</dd>
        <dt>{{ __('User') }}</dt><dd>{{ $user ? '#'.$user->getKey().' '.$user->email : ($item->user_id ? '#'.$item->user_id : __('Not signed in / anonymised')) }}</dd>
        <dt>{{ __('Choice') }}</dt><dd>{{ \BlazingSun\Gdpr\Models\Consent::actionLabel($item->action) }}</dd>
        <dt>{{ __('Services allowed') }}</dt><dd>{{ implode(', ', $item->services ?? []) }}</dd>
        <dt>{{ __('Categories fully allowed') }}</dt><dd>{{ implode(', ', $item->categories ?? []) }}</dd>
        <dt>{{ __('Consent version') }}</dt><dd>{{ $item->consent_version }}</dd>
        <dt>{{ __('Privacy policy version') }}</dt><dd>{{ $item->policy_version ?? '—' }}</dd>
        <dt>{{ __('Banner text hash') }}</dt><dd><code>{{ $item->banner_hash ?? '—' }}</code> ({{ $hashMatches ? __('matches the current banner text') : __('differs from the current banner text or locale') }})</dd>
        <dt>{{ __('Language') }}</dt><dd>{{ $item->locale }}</dd>
        <dt>{{ __('Page') }}</dt><dd>{{ $item->page }}</dd>
        <dt>{{ __('IP (anonymised)') }}</dt><dd>{{ $item->ip ?? '—' }}</dd>
        <dt>{{ __('Browser') }}</dt><dd>{{ $item->user_agent }}</dd>
    </dl>
</div>
@endsection

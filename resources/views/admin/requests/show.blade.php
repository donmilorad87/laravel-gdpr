@extends(config('gdpr.layout.view'))
@section(config('gdpr.layout.title_section'), __('Privacy request'))
@section(config('gdpr.layout.section'))
@php use BlazingSun\Gdpr\Models\DataRequest; @endphp
<div class="gdpr-admin">
    <h2 class="gdpr-page__title">{{ __('Privacy request') }} <code>{{ $item->uuid }}</code></h2>
    @include('gdpr::admin._nav')

    <dl class="gdpr-summary">
        <dt>{{ __('Type') }}</dt><dd>{{ DataRequest::typeLabel($item->type) }}</dd>
        <dt>{{ __('Status') }}</dt><dd>{{ DataRequest::statusLabel($item->status) }}@if ($item->isOverdue()) <strong class="gdpr-badge gdpr-badge--alert">{{ __('Overdue') }}</strong>@endif</dd>
        <dt>{{ __('E-mail') }}</dt><dd>{{ $item->email }}</dd>
        <dt>{{ __('Name') }}</dt><dd>{{ $item->name }}</dd>
        <dt>{{ __('Account') }}</dt><dd>{{ $account ? '#'.$account->getKey() : __('No account') }}</dd>
        <dt>{{ __('Received') }}</dt><dd>{{ $item->received_at?->toDateTimeString() }}</dd>
        <dt>{{ __('Answer by') }}</dt><dd>{{ $item->deadline()?->toDateString() }}</dd>
        @if ($item->extension_reason)<dt>{{ __('Extension reason') }}</dt><dd>{{ $item->extension_reason }}</dd>@endif
        @if ($item->response)<dt>{{ __('Response') }}</dt><dd>{{ $item->response }}</dd>@endif
    </dl>
    <h3>{{ __('Details') }}</h3>
    <p class="gdpr-pre">{{ $item->details }}</p>

    <h3>{{ __('Timeline') }}</h3>
    <ol class="gdpr-timeline">
        @foreach ($events as $event)
            <li class="gdpr-timeline__item"><time datetime="{{ $event->created_at?->toIso8601String() }}">{{ $event->created_at?->toDateTimeString() }}</time>
                — {{ $event->event }} ({{ $event->actor }})@if ($event->note): <span class="gdpr-pre">{{ $event->note }}</span>@endif</li>
        @endforeach
    </ol>

    <h3>{{ __('Actions') }}</h3>
    <div class="gdpr-actions">
        <form method="POST" action="{{ route('gdpr.admin.requests.action', [$item, 'note']) }}" class="gdpr-form">
            @csrf
            <div class="gdpr-field"><label for="gdpr-note">{{ __('Add a note') }}</label><textarea id="gdpr-note" name="note" rows="2" required maxlength="5000"></textarea></div>
            <button class="gdpr-btn gdpr-btn--outline" type="submit">{{ __('Add note') }}</button>
        </form>

        @if ($item->isOpen())
            @if ($item->status === 'received')
                <form method="POST" action="{{ route('gdpr.admin.requests.action', [$item, 'start']) }}">@csrf<button class="gdpr-btn" type="submit">{{ __('Start handling') }}</button></form>
            @endif

            <a class="gdpr-btn gdpr-btn--outline" href="{{ route('gdpr.admin.requests.export', $item) }}">{{ __('Export data for the subject (ZIP)') }}</a>

            <form method="POST" action="{{ route('gdpr.admin.requests.action', [$item, 'extend']) }}" class="gdpr-form">
                @csrf
                <div class="gdpr-field"><label for="gdpr-days">{{ __('Extend by (days, max 60)') }}</label><input id="gdpr-days" name="days" type="number" min="1" max="60" value="30" required></div>
                <div class="gdpr-field"><label for="gdpr-reason">{{ __('Reason (sent to the subject)') }}</label><textarea id="gdpr-reason" name="reason" rows="2" required maxlength="2000"></textarea></div>
                <button class="gdpr-btn gdpr-btn--outline" type="submit">{{ __('Extend') }}</button>
            </form>

            @if ($account)
                <form method="POST" action="{{ route('gdpr.admin.requests.action', [$item, 'erase']) }}" class="gdpr-form" data-gdpr-confirm="{{ __('Erase this account and all its data now? This cannot be undone.') }}">
                    @csrf
                    <div class="gdpr-check"><input id="gdpr-erase" name="confirm" type="checkbox" value="1" required><label for="gdpr-erase">{{ __('I confirm the erasure of this account') }}</label></div>
                    <button class="gdpr-btn gdpr-btn--danger" type="submit">{{ __('Run erasure') }}</button>
                </form>
            @endif

            @foreach (['complete' => __('Complete'), 'reject' => __('Reject')] as $gdprAction => $gdprLabel)
                <form method="POST" action="{{ route('gdpr.admin.requests.action', [$item, $gdprAction]) }}" class="gdpr-form">
                    @csrf
                    <div class="gdpr-field"><label for="gdpr-response-{{ $gdprAction }}">{{ __('Response to the subject') }}</label><textarea id="gdpr-response-{{ $gdprAction }}" name="response" rows="3" required maxlength="10000"></textarea></div>
                    <button class="gdpr-btn @if ($gdprAction === 'reject') gdpr-btn--outline @endif" type="submit">{{ $gdprLabel }}</button>
                </form>
            @endforeach
        @endif
    </div>
</div>
@endsection

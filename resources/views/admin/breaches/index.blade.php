@extends(config('gdpr.layout.view'))
@section(config('gdpr.layout.title_section'), __('Breaches'))
@section(config('gdpr.layout.section'))
<div class="gdpr-admin">
    <h2 class="gdpr-page__title">{{ __('Breaches') }}</h2>
    @include('gdpr::admin._nav')
    <p><a class="gdpr-btn" href="{{ route('gdpr.admin.breaches.create') }}">{{ __('Record a breach') }}</a></p>
    <div class="gdpr-scroll">
        <table class="gdpr-table">
            <thead><tr><th scope="col">{{ __('Title') }}</th><th scope="col">{{ __('Detected') }}</th><th scope="col">{{ __('Risk') }}</th><th scope="col">{{ __('Status') }}</th><th scope="col">{{ __('Authority') }}</th></tr></thead>
            <tbody>
                @forelse ($items as $item)
                    <tr>
                        <td><a href="{{ route('gdpr.admin.breaches.edit', $item) }}">{{ $item->title }}</a></td>
                        <td>{{ $item->detected_at?->toDateTimeString() }}</td>
                        <td>@include('gdpr::admin.breaches._risk', ['risk' => $item->risk])</td>
                        <td>{{ __(ucfirst($item->status)) }}</td>
                        <td>
                            @if ($item->authority_notified_at)
                                {{ __('Notified :date', ['date' => $item->authority_notified_at->toDateTimeString()]) }}
                            @elseif ($item->insideWindow())
                                <span data-gdpr-countdown="{{ $item->authority_deadline->toIso8601String() }}">{{ trans_choice(':count hour left|:count hours left', $item->hoursLeft()) }}</span>
                            @elseif ($item->risk !== 'none')
                                <strong class="gdpr-badge gdpr-badge--alert">{{ __('Deadline passed') }}</strong>
                            @else
                                {{ __('Not required') }}
                            @endif
                        </td>
                    </tr>
                @empty
                    <tr><td colspan="5">{{ __('No breaches recorded.') }}</td></tr>
                @endforelse
            </tbody>
        </table>
    </div>
    {{ $items->links() }}
</div>
@endsection

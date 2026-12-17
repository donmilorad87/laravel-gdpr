@extends(config('gdpr.layout.view'))
@section(config('gdpr.layout.title_section'), __('Consent log'))
@section(config('gdpr.layout.section'))
<div class="gdpr-admin">
    <h2 class="gdpr-page__title">{{ __('Consent log') }}</h2>
    @include('gdpr::admin._nav')

    <form method="GET" class="gdpr-filters">
        <div class="gdpr-field"><label for="gdpr-q">{{ __('Consent id, user id or e-mail') }}</label><input id="gdpr-q" name="q" type="search" value="{{ $filters['q'] ?? '' }}" maxlength="255"></div>
        <div class="gdpr-field"><label for="gdpr-from">{{ __('From') }}</label><input id="gdpr-from" name="from" type="date" value="{{ $filters['from'] ?? '' }}"></div>
        <div class="gdpr-field"><label for="gdpr-to">{{ __('To') }}</label><input id="gdpr-to" name="to" type="date" value="{{ $filters['to'] ?? '' }}"></div>
        <button type="submit" class="gdpr-btn gdpr-btn--outline">{{ __('Search') }}</button>
        <a class="gdpr-btn gdpr-btn--outline" href="{{ route('gdpr.admin.consents.export', request()->query()) }}">{{ __('Download CSV') }}</a>
    </form>

    <div class="gdpr-scroll">
        <table class="gdpr-table">
            <thead><tr><th scope="col">{{ __('Date') }}</th><th scope="col">{{ __('Consent id') }}</th><th scope="col">{{ __('User') }}</th><th scope="col">{{ __('Choice') }}</th><th scope="col">{{ __('Allowed') }}</th></tr></thead>
            <tbody>
                @forelse ($items as $item)
                    <tr>
                        <td>{{ $item->created_at?->toDateTimeString() }}</td>
                        <td><a href="{{ route('gdpr.admin.consents.show', $item) }}"><code>{{ $item->consent_id }}</code></a></td>
                        <td>{{ $item->user_id ? '#'.$item->user_id : '—' }}</td>
                        <td>{{ \BlazingSun\Gdpr\Models\Consent::actionLabel($item->action) }}</td>
                        <td>{{ implode(', ', $item->categories ?? []) }}</td>
                    </tr>
                @empty
                    <tr><td colspan="5">{{ __('Nothing found.') }}</td></tr>
                @endforelse
            </tbody>
        </table>
    </div>
    {{ $items->links() }}
</div>
@endsection

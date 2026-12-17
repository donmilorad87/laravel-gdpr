@extends(config('gdpr.layout.view'))
@section(config('gdpr.layout.title_section'), __('Privacy requests'))
@section(config('gdpr.layout.section'))
<div class="gdpr-admin">
    <h2 class="gdpr-page__title">{{ __('Privacy requests') }}</h2>
    @include('gdpr::admin._nav')

    <form method="GET" class="gdpr-filters">
        <div class="gdpr-field">
            <label for="gdpr-f-status">{{ __('Status') }}</label>
            <select id="gdpr-f-status" name="status">
                <option value="">{{ __('Any') }}</option>
                @foreach ($statuses as $status)
                    <option value="{{ $status }}" @selected(($filters['status'] ?? '') === $status)>{{ \BlazingSun\Gdpr\Models\DataRequest::statusLabel($status) }}</option>
                @endforeach
            </select>
        </div>
        <div class="gdpr-field">
            <label for="gdpr-f-type">{{ __('Type') }}</label>
            <select id="gdpr-f-type" name="type">
                <option value="">{{ __('Any') }}</option>
                @foreach ($types as $type)
                    <option value="{{ $type }}" @selected(($filters['type'] ?? '') === $type)>{{ \BlazingSun\Gdpr\Models\DataRequest::typeLabel($type) }}</option>
                @endforeach
            </select>
        </div>
        <div class="gdpr-check">
            <input type="checkbox" id="gdpr-f-overdue" name="overdue" value="1" @checked(request()->boolean('overdue'))>
            <label for="gdpr-f-overdue">{{ __('Overdue only') }}</label>
        </div>
        <button type="submit" class="gdpr-btn gdpr-btn--outline">{{ __('Filter') }}</button>
    </form>

    <div class="gdpr-scroll">
        <table class="gdpr-table">
            <thead><tr>
                <th scope="col">{{ __('Reference') }}</th><th scope="col">{{ __('Type') }}</th><th scope="col">{{ __('Status') }}</th>
                <th scope="col">{{ __('E-mail') }}</th><th scope="col">{{ __('Received') }}</th><th scope="col">{{ __('Answer by') }}</th>
            </tr></thead>
            <tbody>
                @forelse ($items as $item)
                    <tr>
                        <td><a href="{{ route('gdpr.admin.requests.show', $item) }}"><code>{{ $item->uuid }}</code></a></td>
                        <td>{{ \BlazingSun\Gdpr\Models\DataRequest::typeLabel($item->type) }}</td>
                        <td>{{ \BlazingSun\Gdpr\Models\DataRequest::statusLabel($item->status) }}@if ($item->isOverdue()) <strong class="gdpr-badge gdpr-badge--alert">{{ __('Overdue') }}</strong>@endif</td>
                        <td>{{ $item->email }}</td>
                        <td>{{ $item->received_at?->toDateString() }}</td>
                        <td>{{ $item->deadline()?->toDateString() }}</td>
                    </tr>
                @empty
                    <tr><td colspan="6">{{ __('No requests.') }}</td></tr>
                @endforelse
            </tbody>
        </table>
    </div>
    {{ $items->links() }}
</div>
@endsection

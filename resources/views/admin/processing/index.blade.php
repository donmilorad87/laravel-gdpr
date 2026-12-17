@extends(config('gdpr.layout.view'))
@section(config('gdpr.layout.title_section'), __('Processing register'))
@section(config('gdpr.layout.section'))
<div class="gdpr-admin">
    <h2 class="gdpr-page__title">{{ __('Processing register') }}</h2>
    @include('gdpr::admin._nav')
    <p>
        <a class="gdpr-btn" href="{{ route('gdpr.admin.processing.create') }}">{{ __('Add an activity') }}</a>
        <a class="gdpr-btn gdpr-btn--outline" href="{{ route('gdpr.admin.processing.export') }}">{{ __('Download CSV') }}</a>
    </p>
    <div class="gdpr-scroll">
        <table class="gdpr-table">
            <thead><tr><th scope="col">{{ __('Name') }}</th><th scope="col">{{ __('Purpose') }}</th><th scope="col">{{ __('Legal basis') }}</th><th scope="col">{{ __('Kept for') }}</th><th scope="col">{{ __('Role') }}</th><th scope="col"><span class="gdpr-sr-only">{{ __('Actions') }}</span></th></tr></thead>
            <tbody>
                @foreach ($items as $item)
                    <tr>
                        <td><a href="{{ route('gdpr.admin.processing.edit', $item) }}">{{ $item->name }}</a></td>
                        <td>{{ $item->purpose }}</td>
                        <td>{{ __(\Illuminate\Support\Str::headline($item->legal_basis)) }}</td>
                        <td>{{ $item->retention }}</td>
                        <td>{{ __(ucfirst($item->role)) }}</td>
                        <td>
                            <form method="POST" action="{{ route('gdpr.admin.processing.destroy', $item) }}" data-gdpr-confirm="{{ __('Delete this activity?') }}">
                                @csrf
                                @method('DELETE')
                                <button type="submit" class="gdpr-btn gdpr-btn--outline">{{ __('Delete') }}</button>
                            </form>
                        </td>
                    </tr>
                @endforeach
            </tbody>
        </table>
    </div>
</div>
@endsection

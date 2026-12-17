@extends(config('gdpr.layout.view'))
@section(config('gdpr.layout.title_section'), __('Policies'))
@section(config('gdpr.layout.section'))
@php $gdprDocumentLabels = ['privacy' => __('Privacy policy'), 'terms' => __('Terms'), 'cookies' => __('Cookie policy')]; @endphp
<div class="gdpr-admin">
    <h2 class="gdpr-page__title">{{ __('Policies') }}</h2>
    @include('gdpr::admin._nav')

    @foreach ($documents as $gdprDocument)
        <h3>{{ $gdprDocumentLabels[$gdprDocument] }}</h3>
        @if (($policies[$gdprDocument] ?? collect())->isEmpty())
            <p class="gdpr-muted">{{ __('No version published yet.') }}</p>
        @else
            <div class="gdpr-scroll">
                <table class="gdpr-table">
                    <thead><tr><th scope="col">{{ __('Version') }}</th><th scope="col">{{ __('Title') }}</th><th scope="col">{{ __('Published') }}</th><th scope="col">{{ __('Changes') }}</th><th scope="col">{{ __('Re-consent') }}</th></tr></thead>
                    <tbody>
                        @foreach ($policies[$gdprDocument] as $gdprPolicy)
                            <tr>
                                <td>v{{ $gdprPolicy->version }}</td>
                                <td><a href="{{ $gdprPolicy->publicUrl() }}">{{ $gdprPolicy->title }}</a></td>
                                <td>{{ $gdprPolicy->published_at?->toDateString() }}</td>
                                <td>{{ $gdprPolicy->summary_of_changes }}</td>
                                <td>{{ $gdprPolicy->requires_reconsent ? __('Yes') : __('No') }}</td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
        @endif
    @endforeach

    <h3>{{ __('Publish a new version') }}</h3>
    <form method="POST" action="{{ route('gdpr.admin.policies.store') }}" class="gdpr-form">
        @csrf
        <div class="gdpr-field"><label for="gdpr-document">{{ __('Document') }}</label>
            <select id="gdpr-document" name="document">
                @foreach ($gdprDocumentLabels as $gdprValue => $gdprLabel)
                    <option value="{{ $gdprValue }}" @selected(old('document') === $gdprValue)>{{ $gdprLabel }}</option>
                @endforeach
            </select></div>
        <div class="gdpr-field"><label for="gdpr-title">{{ __('Title') }}</label><input id="gdpr-title" name="title" value="{{ old('title') }}" required maxlength="255"></div>
        <div class="gdpr-field"><label for="gdpr-url">{{ __('Page URL (or enter the text below)') }}</label><input id="gdpr-url" name="url" type="url" value="{{ old('url') }}" maxlength="2048"></div>
        <div class="gdpr-field gdpr-field--wide"><label for="gdpr-body">{{ __('Text') }}</label><textarea id="gdpr-body" name="body" rows="8">{{ old('body') }}</textarea></div>
        <div class="gdpr-field gdpr-field--wide"><label for="gdpr-summary">{{ __('Summary of changes (shown to users)') }}</label><textarea id="gdpr-summary" name="summary_of_changes" rows="2" maxlength="5000">{{ old('summary_of_changes') }}</textarea></div>
        <div class="gdpr-check"><input type="checkbox" id="gdpr-requires" name="requires_reconsent" value="1" @checked(old('requires_reconsent'))>
            <label for="gdpr-requires">{{ __('Users must accept this version again (and every visitor is asked about cookies again)') }}</label></div>
        <button type="submit" class="gdpr-btn">{{ __('Publish') }}</button>
    </form>
</div>
@endsection

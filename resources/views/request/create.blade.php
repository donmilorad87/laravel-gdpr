@extends(config('gdpr.layout.view'))
@section(config('gdpr.layout.title_section'), __('Privacy request'))
@section(config('gdpr.layout.section'))
<section class="gdpr-page">
    <h2 class="gdpr-page__title">{{ __('Privacy request') }}</h2>
    <p>{{ __('Use this form to exercise your rights under the GDPR: access, correction, erasure, restriction, portability or objection. We answer within 30 days.') }}</p>
    @auth
        <p>{{ __('You are signed in, so you can download or delete your data yourself.') }} <a href="{{ route('gdpr.privacy.index') }}">{{ __('Open your privacy settings') }}</a></p>
    @endauth
    @include('gdpr::partials.status')

    <form method="POST" action="{{ route('gdpr.request.store') }}" class="gdpr-form">
        @csrf
        <div class="gdpr-field">
            <label for="gdpr-type">{{ __('What would you like us to do?') }}</label>
            <select id="gdpr-type" name="type" required>
                @foreach ($types as $type)
                    <option value="{{ $type }}" @selected(old('type') === $type)>{{ \BlazingSun\Gdpr\Models\DataRequest::typeLabel($type) }}</option>
                @endforeach
            </select>
        </div>
        <div class="gdpr-field">
            <label for="gdpr-email">{{ __('E-mail') }}</label>
            <input id="gdpr-email" type="email" name="email" value="{{ old('email') }}" required maxlength="255" autocomplete="email">
        </div>
        <div class="gdpr-field">
            <label for="gdpr-name">{{ __('Name (optional)') }}</label>
            <input id="gdpr-name" type="text" name="name" value="{{ old('name') }}" maxlength="255" autocomplete="name">
        </div>
        <div class="gdpr-field">
            <label for="gdpr-details">{{ __('Details') }}</label>
            <textarea id="gdpr-details" name="details" rows="5" maxlength="5000">{{ old('details') }}</textarea>
        </div>
        <div class="gdpr-check">
            <input type="checkbox" id="gdpr-notice" name="privacy_notice" value="1" required>
            <label for="gdpr-notice">{{ __('We use these details only to verify and answer your request, and keep them for 36 months after it is closed.') }}</label>
        </div>
        <button type="submit" class="gdpr-btn">{{ __('Send request') }}</button>
    </form>
</section>
@endsection

@extends(config('gdpr.layout.view'))
@section(config('gdpr.layout.title_section'), __('Privacy'))
@section(config('gdpr.layout.section'))
@php
    $gdprSections = ['data' => __('My data'), 'profile' => __('Profile details'), 'download' => __('Download my data'), 'consents' => __('Consents'), 'requests' => __('Requests'), 'delete' => __('Delete my account')];
@endphp
<div class="gdpr-zone" data-gdpr-zone>
    <h2 class="gdpr-page__title">{{ __('Privacy') }}</h2>
    @include('gdpr::partials.status')

    <nav class="gdpr-zone__nav" aria-label="{{ __('Privacy sections') }}">
        <ul class="gdpr-zone__tabs">
            @foreach ($gdprSections as $gdprId => $gdprLabel)
                <li><a class="gdpr-zone__tab" href="#{{ $gdprId }}" data-gdpr-tab="{{ $gdprId }}">{{ $gdprLabel }}</a></li>
            @endforeach
        </ul>
    </nav>

    <section class="gdpr-zone__section" id="data" data-gdpr-section="data" aria-labelledby="gdpr-h-data">
        <h3 id="gdpr-h-data">{{ __('My data') }}</h3>
        <p>{{ __('Everything we hold about you, grouped by where it comes from.') }}</p>
        @foreach ($export['groups'] as $gdprGroup)
            <details class="gdpr-zone__group">
                <summary>{{ $gdprGroup['label'] }} ({{ count($gdprGroup['items']) }})</summary>
                @forelse ($gdprGroup['items'] as $gdprItem)
                    <dl class="gdpr-zone__item">
                        @foreach ($gdprItem as $gdprField => $gdprValue)
                            <dt>{{ $gdprField }}</dt>
                            <dd>@include('gdpr::partials.value', ['value' => $gdprValue])</dd>
                        @endforeach
                    </dl>
                @empty
                    <p class="gdpr-muted">{{ __('Nothing stored.') }}</p>
                @endforelse
            </details>
        @endforeach
    </section>

    <section class="gdpr-zone__section" id="profile" data-gdpr-section="profile" aria-labelledby="gdpr-h-profile">
        <h3 id="gdpr-h-profile">{{ __('Profile details') }}</h3>
        <p>{{ __('Optional details, for example to send you a prize. Correct or remove them at any time.') }}</p>
        <form method="POST" action="{{ route('gdpr.privacy.profile') }}" class="gdpr-form">
            @csrf
            @method('PUT')
            <div class="gdpr-field">
                <label for="gdpr-full-name">{{ __('Full name') }}</label>
                <input id="gdpr-full-name" name="full_name" type="text" maxlength="255" autocomplete="name" value="{{ old('full_name', $user->full_name) }}">
            </div>
            <div class="gdpr-field">
                <label for="gdpr-phone">{{ __('Phone') }}</label>
                <input id="gdpr-phone" name="phone" type="tel" maxlength="32" autocomplete="tel" value="{{ old('phone', $user->phone) }}">
            </div>
            <div class="gdpr-field">
                <label for="gdpr-address">{{ __('Address') }}</label>
                <input id="gdpr-address" name="address" type="text" maxlength="255" autocomplete="street-address" value="{{ old('address', $user->address) }}">
            </div>
            <div class="gdpr-field">
                <label for="gdpr-info">{{ __('Additional information') }}</label>
                <textarea id="gdpr-info" name="info" rows="3" maxlength="2000">{{ old('info', $user->info) }}</textarea>
            </div>
            <div class="gdpr-check">
                <input id="gdpr-marketing" name="marketing_opt_in" type="checkbox" value="1" @checked(old('marketing_opt_in', $user->marketing_opt_in))>
                <label for="gdpr-marketing">{{ __('Send me news and offers by e-mail') }}
                    @if ($user->marketing_opt_in && $user->marketing_opt_in_at)
                        <small class="gdpr-muted">({{ __('since :date', ['date' => \Illuminate\Support\Carbon::parse($user->marketing_opt_in_at)->toDateString()]) }})</small>
                    @endif
                </label>
            </div>
            <button type="submit" class="gdpr-btn">{{ __('Save') }}</button>
        </form>
        <p class="gdpr-muted">{{ __('To correct something you cannot edit here, send a rectification request below.') }}</p>
    </section>

    <section class="gdpr-zone__section" id="download" data-gdpr-section="download" aria-labelledby="gdpr-h-download">
        <h3 id="gdpr-h-download">{{ __('Download my data') }}</h3>
        <p>{{ __('A ZIP file with your data in a machine-readable file (JSON) and a page you can open in any browser.') }}</p>
        <a class="gdpr-btn" href="{{ route('gdpr.privacy.export') }}" download>{{ __('Download my data') }}</a>
    </section>

    <section class="gdpr-zone__section" id="consents" data-gdpr-section="consents" aria-labelledby="gdpr-h-consents">
        <h3 id="gdpr-h-consents">{{ __('Consents') }}</h3>
        <h4>{{ __('Cookies on this device') }}</h4>
        <p>
            @if ($consent->decided())
                {{ __('Allowed: :list', ['list' => implode(', ', array_map(fn ($key) => __(app(\BlazingSun\Gdpr\Consent\Catalog::class)->categories()[$key]['label'] ?? $key), $consent->categories()))]) }}
            @else
                {{ __('You have not made a choice on this device yet.') }}
            @endif
        </p>
        <p><button type="button" class="gdpr-btn gdpr-btn--outline" data-gdpr-consent-open>{{ __('Change your cookie choices') }}</button></p>

        <h4>{{ __('Consent history') }}</h4>
        @if ($history->isEmpty())
            <p class="gdpr-muted">{{ __('No choices recorded while you were signed in.') }}</p>
        @else
            <div class="gdpr-scroll">
                <table class="gdpr-table">
                    <thead><tr><th scope="col">{{ __('Date') }}</th><th scope="col">{{ __('Choice') }}</th><th scope="col">{{ __('Allowed') }}</th><th scope="col">{{ __('Consent id') }}</th></tr></thead>
                    <tbody>
                        @foreach ($history as $gdprRow)
                            <tr>
                                <td>{{ $gdprRow->created_at?->toDateTimeString() }}</td>
                                <td>{{ \BlazingSun\Gdpr\Models\Consent::actionLabel($gdprRow->action) }}</td>
                                <td>{{ implode(', ', $gdprRow->categories ?? []) }}</td>
                                <td><code>{{ $gdprRow->consent_id }}</code></td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
        @endif

        <h4>{{ __('Accepted documents') }}</h4>
        @if ($acceptances->isEmpty())
            <p class="gdpr-muted">{{ __('Nothing recorded.') }}</p>
        @else
            <ul>
                @foreach ($acceptances as $gdprAcceptance)
                    <li>{{ $gdprAcceptance->document === 'age' ? __('Minimum age (:age)', ['age' => $gdprAcceptance->version]) : __(ucfirst($gdprAcceptance->document)).' v'.$gdprAcceptance->version }} — {{ $gdprAcceptance->accepted_at->toDateString() }}</li>
                @endforeach
            </ul>
        @endif
    </section>

    <section class="gdpr-zone__section" id="requests" data-gdpr-section="requests" aria-labelledby="gdpr-h-requests">
        <h3 id="gdpr-h-requests">{{ __('Requests') }}</h3>
        <p>{{ __('Ask us to restrict or stop processing, or to correct data you cannot edit yourself. We answer within 30 days.') }}</p>
        <form method="POST" action="{{ route('gdpr.privacy.requests.store') }}" class="gdpr-form">
            @csrf
            <div class="gdpr-field">
                <label for="gdpr-request-type">{{ __('Request') }}</label>
                <select id="gdpr-request-type" name="type" required>
                    @foreach ($requestTypes as $gdprType)
                        <option value="{{ $gdprType }}" @selected(old('type') === $gdprType)>{{ \BlazingSun\Gdpr\Models\DataRequest::typeLabel($gdprType) }}</option>
                    @endforeach
                </select>
            </div>
            <div class="gdpr-field">
                <label for="gdpr-request-details">{{ __('Details') }}</label>
                <textarea id="gdpr-request-details" name="details" rows="4" maxlength="5000" required>{{ old('details') }}</textarea>
            </div>
            <button type="submit" class="gdpr-btn">{{ __('Send request') }}</button>
        </form>
        @if ($requests->isNotEmpty())
            <div class="gdpr-scroll">
                <table class="gdpr-table">
                    <thead><tr><th scope="col">{{ __('Reference') }}</th><th scope="col">{{ __('Request') }}</th><th scope="col">{{ __('Status') }}</th><th scope="col">{{ __('Answer by') }}</th></tr></thead>
                    <tbody>
                        @foreach ($requests as $gdprRequest)
                            <tr>
                                <td><code>{{ $gdprRequest->uuid }}</code></td>
                                <td>{{ \BlazingSun\Gdpr\Models\DataRequest::typeLabel($gdprRequest->type) }}</td>
                                <td>{{ \BlazingSun\Gdpr\Models\DataRequest::statusLabel($gdprRequest->status) }}</td>
                                <td>{{ $gdprRequest->deadline()?->toDateString() }}</td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
        @endif
    </section>

    <section class="gdpr-zone__section" id="delete" data-gdpr-section="delete" aria-labelledby="gdpr-h-delete">
        <h3 id="gdpr-h-delete">{{ __('Delete my account') }}</h3>
        @if ($isAdmin)
            <p>{{ __('Administrators cannot delete their own account here. Hand over the administrator role first.') }}</p>
        @else
            <p>{{ __('This deletes your account and everything linked to it. It cannot be undone. Records we must keep by law (such as proof of cookie consent) are kept without your name.') }}</p>
            <form method="POST" action="{{ route('gdpr.privacy.destroy') }}" class="gdpr-form" data-gdpr-confirm="{{ __('Delete your account and all your data now?') }}">
                @csrf
                @method('DELETE')
                <div class="gdpr-field">
                    <label for="gdpr-password">{{ __('Current password') }}</label>
                    <input id="gdpr-password" name="password" type="password" required autocomplete="current-password">
                </div>
                <div class="gdpr-check">
                    <input id="gdpr-confirm" name="confirm" type="checkbox" value="1" required>
                    <label for="gdpr-confirm">{{ __('I understand that my account and data will be deleted for good.') }}</label>
                </div>
                <button type="submit" class="gdpr-btn gdpr-btn--danger">{{ __('Delete my account') }}</button>
            </form>
        @endif
    </section>
</div>
@endsection

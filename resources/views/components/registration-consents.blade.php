{{--
    Registration checkboxes (spec §8). Put inside the host's registration <form>, then on submit:
    $request->validate([...your rules, ...Gdpr::registrationRules()]); and after creating the user Gdpr::recordRegistration($user, $request);
--}}
@php
    $gdprTerms = \BlazingSun\Gdpr\Models\Policy::current('terms');
    $gdprPrivacy = \BlazingSun\Gdpr\Models\Policy::current('privacy');
    $gdprAge = app(\BlazingSun\Gdpr\Settings::class)->retention()['minimum_age'];
    $errors ??= new \Illuminate\Support\ViewErrorBag; // also renders outside the "web" middleware
@endphp
<fieldset class="gdpr-consents">
    <legend class="gdpr-consents__legend">{{ __('Your consent') }}</legend>

    <div class="gdpr-check">
        <input type="checkbox" id="gdpr_terms" name="gdpr_terms" value="1" required @checked(old('gdpr_terms')) @error('gdpr_terms') aria-invalid="true" aria-describedby="gdpr_terms-error" @enderror>
        @php
            $gdprLink = fn ($policy, string $label) => $policy
                ? '<a href="'.e($policy->publicUrl()).'" target="_blank" rel="noopener">'.e($label).' (v'.$policy->version.')</a>'
                : e($label);
        @endphp
        {{-- Translations are trusted files; the inserted links are escaped above. --}}
        <label for="gdpr_terms">{!! __('I accept the :terms and the :privacy', ['terms' => $gdprLink($gdprTerms, __('Terms')), 'privacy' => $gdprLink($gdprPrivacy, __('Privacy Policy'))]) !!}</label>
        @error('gdpr_terms')<p class="gdpr-field-error" id="gdpr_terms-error">{{ $message }}</p>@enderror
    </div>

    <div class="gdpr-check">
        <input type="checkbox" id="gdpr_age" name="gdpr_age" value="1" required @checked(old('gdpr_age')) @error('gdpr_age') aria-invalid="true" aria-describedby="gdpr_age-error" @enderror>
        <label for="gdpr_age">{{ __('I am at least :age years old', ['age' => $gdprAge]) }}</label>
        @error('gdpr_age')<p class="gdpr-field-error" id="gdpr_age-error">{{ $message }}</p>@enderror
    </div>

    <div class="gdpr-check">
        <input type="checkbox" id="gdpr_marketing" name="gdpr_marketing" value="1" @checked(old('gdpr_marketing'))>
        <label for="gdpr_marketing">{{ __('Send me news and offers by e-mail (optional, you can unsubscribe at any time)') }}</label>
    </div>
</fieldset>

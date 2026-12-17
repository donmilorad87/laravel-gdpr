<div class="gdpr-row" data-gdpr-row>
    <div class="gdpr-field"><label for="gdpr-svc-key-{{ $i }}">{{ __('Key') }}</label>
        <input id="gdpr-svc-key-{{ $i }}" name="services[{{ $i }}][key]" value="{{ $row['key'] ?? '' }}" maxlength="40" pattern="[a-z0-9_\-]+"></div>
    <div class="gdpr-field"><label for="gdpr-svc-name-{{ $i }}">{{ __('Name') }}</label>
        <input id="gdpr-svc-name-{{ $i }}" name="services[{{ $i }}][name]" value="{{ $row['name'] ?? '' }}" maxlength="120"></div>
    <div class="gdpr-field"><label for="gdpr-svc-cat-{{ $i }}">{{ __('Category') }}</label>
        <select id="gdpr-svc-cat-{{ $i }}" name="services[{{ $i }}][category]">
            @foreach ($catalog->categories() as $gdprKey => $gdprCategory)
                <option value="{{ $gdprKey }}" @selected(($row['category'] ?? '') === $gdprKey)>{{ __($gdprCategory['label']) }}</option>
            @endforeach
        </select></div>
    @foreach ($gdprServiceFields as $gdprField => $gdprLabel)
        <div class="gdpr-field"><label for="gdpr-svc-{{ $gdprField }}-{{ $i }}">{{ $gdprLabel }}</label>
            <input id="gdpr-svc-{{ $gdprField }}-{{ $i }}" name="services[{{ $i }}][{{ $gdprField }}]" value="{{ $row[$gdprField] ?? '' }}" maxlength="1000"></div>
    @endforeach
    @if ($canEditScripts)
        <div class="gdpr-field gdpr-field--wide"><label for="gdpr-svc-script-{{ $i }}">{{ __('Script (HTML, loaded only after consent)') }}</label>
            <textarea id="gdpr-svc-script-{{ $i }}" name="services[{{ $i }}][script]" rows="3" maxlength="20000" spellcheck="false">{{ $row['script'] ?? '' }}</textarea></div>
    @elseif (($row['script'] ?? '') !== '')
        <p class="gdpr-muted">{{ __('This service has a script, which only a super-administrator can change.') }}</p>
    @endif
</div>

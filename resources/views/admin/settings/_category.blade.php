<div class="gdpr-row" data-gdpr-row>
    <div class="gdpr-field"><label for="gdpr-cat-key-{{ $i }}">{{ __('Key') }}</label>
        <input id="gdpr-cat-key-{{ $i }}" name="categories[{{ $i }}][key]" value="{{ $row['key'] ?? '' }}" maxlength="40" pattern="[a-z0-9_\-]+" @if (($row['key'] ?? '') === 'necessary') readonly @endif></div>
    <div class="gdpr-field"><label for="gdpr-cat-label-{{ $i }}">{{ __('Name') }}</label>
        <input id="gdpr-cat-label-{{ $i }}" name="categories[{{ $i }}][label]" value="{{ $row['label'] ?? '' }}" maxlength="80"></div>
    <div class="gdpr-field gdpr-field--wide"><label for="gdpr-cat-desc-{{ $i }}">{{ __('Description') }}</label>
        <textarea id="gdpr-cat-desc-{{ $i }}" name="categories[{{ $i }}][description]" rows="2" maxlength="500">{{ $row['description'] ?? '' }}</textarea></div>
</div>

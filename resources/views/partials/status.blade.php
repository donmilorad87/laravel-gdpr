@if (session('gdpr_status'))
    <p class="gdpr-notice gdpr-notice--success" role="status">{{ session('gdpr_status') }}</p>
@endif
@if ($errors->any())
    <div class="gdpr-notice gdpr-notice--error" role="alert">
        <p>{{ __('Please correct the following:') }}</p>
        <ul>
            @foreach ($errors->all() as $error)
                <li>{{ $error }}</li>
            @endforeach
        </ul>
    </div>
@endif

@php
    $gdprLabels = [
        'consents_deleted' => __('Consent records deleted'), 'requests_deleted' => __('Closed requests deleted'),
        'unverified_deleted' => __('Unconfirmed requests deleted'), 'inactive_warned' => __('Inactive accounts warned'),
        'inactive_erased' => __('Inactive accounts erased'), 'overdue_requests' => __('Overdue requests'), 'urgent_breaches' => __('Breaches due within 24 hours'),
    ];
@endphp
<dl class="gdpr-summary">
    @foreach ($summary as $gdprKey => $gdprCount)
        <dt>{{ $gdprLabels[$gdprKey] ?? $gdprKey }}</dt><dd>{{ $gdprCount }}</dd>
    @endforeach
</dl>

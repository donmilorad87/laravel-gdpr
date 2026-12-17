@php $gdprRisks = ['none' => __('No risk'), 'low' => __('Low'), 'risk' => __('Risk'), 'high' => __('High risk')]; @endphp
<span class="gdpr-badge gdpr-badge--risk-{{ $risk }}">{{ $gdprRisks[$risk] ?? $risk }}</span>

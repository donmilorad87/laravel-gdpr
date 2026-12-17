@extends(config('gdpr.layout.view'))
@section(config('gdpr.layout.title_section'), $policy->title)
@section(config('gdpr.layout.section'))
<article class="gdpr-page gdpr-policy">
    <h2 class="gdpr-page__title">{{ $policy->title }}</h2>
    <p class="gdpr-muted">{{ __('Version :version, published :date', ['version' => $policy->version, 'date' => $policy->published_at?->toDateString()]) }}</p>
    <div class="gdpr-policy__body">{!! nl2br(e($policy->body)) !!}</div>
</article>
@endsection

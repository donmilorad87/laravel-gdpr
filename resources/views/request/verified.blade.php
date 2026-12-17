@extends(config('gdpr.layout.view'))
@section(config('gdpr.layout.title_section'), __('Request confirmed'))
@section(config('gdpr.layout.section'))
<section class="gdpr-page">
    <h2 class="gdpr-page__title">{{ __('Request confirmed') }}</h2>
    <p>{{ __('Thank you. Your reference is :reference. We will answer by :date.', ['reference' => $request->uuid, 'date' => $request->due_at->toDateString()]) }}</p>
</section>
@endsection

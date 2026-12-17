<x-mail::message>
# {{ $status === 'completed' ? __('Your privacy request is complete') : __('Your privacy request was declined') }}

{{ __('Reference: :reference', ['reference' => $reference]) }}

{{ $response }}

@if ($status === 'rejected')
{{ __('If you disagree, you can lodge a complaint with a supervisory authority or seek a judicial remedy (Art. 77–79).') }}
@endif
</x-mail::message>

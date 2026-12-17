<x-mail::message>
# {{ __('We received your privacy request') }}

{{ __('Request: :type', ['type' => \BlazingSun\Gdpr\Models\DataRequest::typeLabel($type)]) }}<br>
{{ __('Reference: :reference', ['reference' => $reference]) }}<br>
{{ __('We will answer by :date.', ['date' => $due]) }}

{{ __('Keep this reference if you contact us about the request.') }}
</x-mail::message>

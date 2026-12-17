<x-mail::message>
# {{ __('New privacy request') }}

{{ __('Request: :type', ['type' => \BlazingSun\Gdpr\Models\DataRequest::typeLabel($type)]) }}<br>
{{ __('Reference: :reference', ['reference' => $reference]) }}<br>
{{ __('Answer by: :date', ['date' => $due]) }}

<x-mail::button :url="$url">
{{ __('Open the request') }}
</x-mail::button>
</x-mail::message>

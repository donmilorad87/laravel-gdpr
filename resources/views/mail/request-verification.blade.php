<x-mail::message>
# {{ __('Confirm your privacy request') }}

{{ __('We received a privacy request (:type) for this e-mail address on :site. To protect your data, please confirm that you sent it.', ['type' => \BlazingSun\Gdpr\Models\DataRequest::typeLabel($type), 'site' => $siteName]) }}

<x-mail::button :url="$url">
{{ __('Confirm my request') }}
</x-mail::button>

{{ __('The link works once and expires in :hours hours. If you did not send this request, ignore this e-mail and nothing will happen.', ['hours' => $hours]) }}
</x-mail::message>

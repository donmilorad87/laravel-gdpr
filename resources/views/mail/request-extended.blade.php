<x-mail::message>
# {{ __('Your privacy request needs more time') }}

{{ __('Reference: :reference', ['reference' => $reference]) }}

{{ __('We need more time to answer your request, as the GDPR allows for complex or numerous requests (Art. 12(3)). We will answer by :date.', ['date' => $until]) }}

**{{ __('Reason') }}:** {{ $reason }}
</x-mail::message>

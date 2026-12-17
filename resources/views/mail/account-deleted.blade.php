<x-mail::message>
# {{ __('Your account was deleted') }}

{{ __('As you asked, your account on :site and the personal data linked to it were deleted.', ['site' => $siteName]) }}

{{ __('Records we must keep to prove we respected your choices (such as cookie consent) are kept without your name or address.') }}

{{ __('If you did not ask for this, contact us right away.') }}
</x-mail::message>

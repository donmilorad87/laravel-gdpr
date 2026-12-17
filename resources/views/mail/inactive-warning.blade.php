<x-mail::message>
# {{ __('Your account will be deleted') }}

{{ __('You have not signed in to :site for a long time. To keep only the data we need, we will delete your account and its data in :days days.', ['site' => $siteName, 'days' => $days]) }}

{{ __('To keep your account, simply sign in before then.') }}

<x-mail::button :url="$url">
{{ __('Sign in') }}
</x-mail::button>
</x-mail::message>

<!DOCTYPE html>
<html lang="{{ app()->getLocale() }}">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>{{ __('Your personal data') }} · {{ config('app.name') }}</title>
    <style>
        body { font: 16px/1.5 system-ui, sans-serif; margin: 2rem auto; max-width: 60rem; padding: 0 1rem; color: #1d2a24; }
        table { border-collapse: collapse; width: 100%; margin-bottom: 1.5rem; }
        th, td { border: 1px solid #ccd; padding: .4rem .6rem; text-align: left; vertical-align: top; overflow-wrap: anywhere; }
        th { width: 30%; background: #f3f5f4; }
    </style>
</head>
<body>
    <h1>{{ __('Your personal data') }}</h1>
    <p>{{ __('Exported from :site on :date for :email.', ['site' => config('app.name'), 'date' => $export['exported_at'], 'email' => $export['subject']['email']]) }}</p>
    @foreach ($export['groups'] as $group)
        <h2>{{ $group['label'] }}</h2>
        @forelse ($group['items'] as $item)
            <table>
                @foreach ($item as $field => $value)
                    <tr><th scope="row">{{ $field }}</th><td>@include('gdpr::partials.value', ['value' => $value])</td></tr>
                @endforeach
            </table>
        @empty
            <p>{{ __('Nothing stored.') }}</p>
        @endforelse
    @endforeach
</body>
</html>

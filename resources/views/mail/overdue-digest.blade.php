<x-mail::message>
# {{ __('GDPR: overdue requests and breach deadlines') }}

@if ($requests !== [])
## {{ __('Overdue requests') }}

@foreach ($requests as $row)
- {{ $row['reference'] }} — {{ \BlazingSun\Gdpr\Models\DataRequest::typeLabel($row['type']) }} — {{ __('due :date', ['date' => $row['due']]) }}
@endforeach
@endif

@if ($breaches !== [])
## {{ __('Breaches to report within 24 hours') }}

@foreach ($breaches as $row)
- {{ $row['title'] }} — {{ __('deadline :date', ['date' => $row['deadline']]) }}
@endforeach
@endif

<x-mail::button :url="$url">
{{ __('Open the GDPR dashboard') }}
</x-mail::button>
</x-mail::message>

{{-- One exported value as text. --}}
@if (is_bool($value)){{ $value ? __('Yes') : __('No') }}@elseif ($value === null || $value === '')<span class="gdpr-muted">—</span>@else{{ $value }}@endif

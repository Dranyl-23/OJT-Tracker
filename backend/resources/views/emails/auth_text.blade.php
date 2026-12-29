{{ config('app.name', 'OJT Duty Hours Tracker') }} — {{ strtoupper($eyebrow) }}

{{ $headline }}

Hi {{ $recipientName }},

@foreach ($bodyLines as $line)
{{ $line }}

@endforeach
{{ $actionText }}:
{{ $actionUrl }}
@if (! empty($secondaryActionText) && ! empty($secondaryActionUrl))

{{ $secondaryActionText }}:
{{ $secondaryActionUrl }}
@endif

{{ $callout }}

--
{{ config('app.name', 'OJT Duty Hours Tracker') }}
{{ rtrim((string) config('app.frontend_url', config('app.url')), '/') }}

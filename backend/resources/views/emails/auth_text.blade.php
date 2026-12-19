{{ config('app.name', 'OJT Duty Hours Tracker') }} — {{ strtoupper($eyebrow) }}

{{ $headline }}

Hi {{ $recipientName }},

@foreach ($bodyLines as $line)
{{ $line }}

@endforeach
{{ $actionText }}:
{{ $actionUrl }}

{{ $callout }}

--
{{ config('app.name', 'OJT Duty Hours Tracker') }}
{{ rtrim((string) config('app.frontend_url', config('app.url')), '/') }}

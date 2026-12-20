<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <title>OJT DTR &amp; Weekly Narrative — {{ $packet['from'] }} to {{ $packet['to'] }}</title>
    @include('reports.partials.styles')
</head>
<body>
    @include('reports.partials.ph_dtr_section', ['packet' => $packet, 'user' => $user])
    <div class="page-break"></div>
    @include('reports.partials.narrative_section', ['packet' => $packet, 'user' => $user])
</body>
</html>

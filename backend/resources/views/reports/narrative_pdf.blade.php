<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <title>OJT Weekly Narrative Journal — {{ $packet['from'] }} to {{ $packet['to'] }}</title>
    @include('reports.partials.styles')
</head>
<body>
    @include('reports.partials.narrative_section', ['packet' => $packet, 'user' => $user])
</body>
</html>

@php
    $mins = fn (?int $m): string => $m === null ? '—' : intdiv($m, 60).'h '.str_pad((string) ($m % 60), 2, '0', STR_PAD_LEFT).'m';
    $nt = $packet['narrative_totals'];
@endphp

@include('reports.partials.doc_header', [
    'title' => 'Weekly Narrative Journal',
    'subtitle' => 'Accomplishment log grouped by training week (informative entries do not alter official DTR hours).',
    'packet' => $packet,
    'user' => $user,
])

<table class="summary-strip">
    <tr>
        <td><div class="meta-label">Training Weeks</div><div class="meta-value">{{ $nt['weeks'] }}</div></td>
        <td><div class="meta-label">Journal Entries</div><div class="meta-value">{{ $nt['entries'] }}</div></td>
        <td><div class="meta-label">Estimated Activity Time</div><div class="meta-value">{{ $mins($nt['informative_minutes']) }}</div></td>
        <td><div class="meta-label">Period Duty Rendered</div><div class="meta-value">{{ $mins($packet['totals']['rendered_minutes']) }}</div></td>
        <td><div class="meta-label">Term Total Rendered</div><div class="meta-value">{{ $mins($packet['cumulative_rendered_minutes']) }}</div></td>
    </tr>
</table>

@if (count($packet['narrative_weeks']) === 0)
    <div class="empty-box">No daily activity journal entries were logged between {{ $packet['from'] }} and {{ $packet['to'] }}.</div>
@else
    @foreach ($packet['narrative_weeks'] as $week)
        <div class="week-card">
            <table class="week-head">
                <tr>
                    <td>Week {{ $week['number'] }} · {{ $week['label'] }}</td>
                    <td style="text-align: right;">
                        Duty rendered: {{ $mins($week['rendered_minutes']) }}
                        @if ($week['informative_minutes'] > 0)
                            · Logged activity estimate: {{ $mins($week['informative_minutes']) }}
                        @endif
                    </td>
                </tr>
            </table>
            <table class="narrative-table">
                <thead>
                    <tr>
                        <th style="width: 14%;">Date</th>
                        <th style="width: 70%;">Task &amp; Narrative Description</th>
                        <th style="width: 16%; text-align: right;">Time Reference</th>
                    </tr>
                </thead>
                <tbody>
                    @foreach ($week['entries'] as $entry)
                        <tr>
                            <td>
                                <strong>{{ $entry['date'] }}</strong><br>
                                <span class="muted">{{ $entry['day_short'] }}</span>
                            </td>
                            <td>
                                <div class="entry-title">{{ $entry['title'] }}</div>
                                @if (! empty($entry['description']))
                                    <div class="entry-desc">{{ $entry['description'] }}</div>
                                @endif
                            </td>
                            <td style="text-align: right;">
                                @if ($entry['duration_minutes'] !== null)
                                    {{ $mins($entry['duration_minutes']) }} est.
                                @else
                                    —
                                @endif
                                @if ($entry['linked_session_minutes'] !== null)
                                    <br><span class="muted">Shift: {{ $mins($entry['linked_session_minutes']) }}</span>
                                @endif
                            </td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
        </div>
    @endforeach
@endif

@include('reports.partials.signatures', ['packet' => $packet, 'user' => $user])

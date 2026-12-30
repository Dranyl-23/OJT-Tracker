@php
    $mins = fn (?int $m): string => $m === null ? '—' : intdiv($m, 60).'h '.str_pad((string) ($m % 60), 2, '0', STR_PAD_LEFT).'m';
    $t = $packet['totals'];
@endphp

@include('reports.partials.doc_header', [
    'title' => 'Daily Time Record (DTR)',
    'subtitle' => 'Philippine OJT AM/PM attendance record and rendered hours summary.',
    'packet' => $packet,
    'user' => $user,
])

<table class="summary-strip">
    <tr>
        <td><div class="meta-label">Days Present</div><div class="meta-value">{{ $t['days_present'] }} ({{ $t['sessions'] }} shifts)</div></td>
        <td><div class="meta-label">Period Rendered</div><div class="meta-value">{{ $mins($t['rendered_minutes']) }}</div></td>
        <td><div class="meta-label">Regular / Overtime</div><div class="meta-value">{{ $mins($t['regular_minutes']) }} / {{ $mins($t['overtime_minutes']) }}</div></td>
        <td><div class="meta-label">Breaks Deducted</div><div class="meta-value">{{ $mins($t['break_minutes']) }}</div></td>
        <td>
            <div class="meta-label">Term Progress</div>
            <div class="meta-value">{{ $mins($packet['cumulative_rendered_minutes']) }} / {{ intdiv($packet['required_minutes'], 60) }}h</div>
            @if (! empty($packet['prior_rendered_minutes']))
                <div class="muted" style="font-size: 8px; margin-top: 2px;">Incl. {{ $mins($packet['prior_rendered_minutes']) }} prior (self-declared)</div>
            @endif
        </td>
    </tr>
</table>

@if ($t['condensed'])
    <p class="muted" style="margin-bottom: 6px;">
        Showing active duty dates and calendar overrides across {{ $t['span_days'] }} days (select a 15-day cutoff or monthly range for full blank-day rows).
    </p>
@endif

@if (count($packet['dtr_days']) === 0)
    <div class="empty-box">No completed duty sessions or calendar overrides recorded within this date range.</div>
@else
    <table class="dtr-table">
        <thead>
            <tr>
                <th class="center" style="width: 6%;">Day</th>
                <th style="width: 11%;">Date</th>
                <th class="center" style="width: 11%;">AM In</th>
                <th class="center" style="width: 11%;">AM Out</th>
                <th class="center" style="width: 11%;">PM In</th>
                <th class="center" style="width: 11%;">PM Out</th>
                <th class="num" style="width: 11%;">Rendered</th>
                <th>Remarks</th>
            </tr>
        </thead>
        <tbody>
            @foreach ($packet['dtr_days'] as $day)
                <tr class="{{ ! $day['has_sessions'] ? 'weekend' : '' }}">
                    <td class="center">{{ $day['day_short'] }}</td>
                    <td>{{ $day['date'] }}</td>
                    <td class="center">{{ $day['am_in'] }}</td>
                    <td class="center">{{ $day['am_out'] }}</td>
                    <td class="center">{{ $day['pm_in'] }}</td>
                    <td class="center">{{ $day['pm_out'] }}</td>
                    <td class="num">
                        @if ($day['has_sessions'])
                            <strong>{{ $mins($day['rendered_minutes']) }}</strong>
                        @else
                            —
                        @endif
                    </td>
                    <td>{{ $day['remarks'] !== '' ? $day['remarks'] : '—' }}</td>
                </tr>
            @endforeach
            <tr class="totals-row">
                <td colspan="6">PERIOD TOTAL ({{ $t['days_present'] }} active day{{ $t['days_present'] === 1 ? '' : 's' }} · {{ $t['sessions'] }} completed session{{ $t['sessions'] === 1 ? '' : 's' }})</td>
                <td class="num">{{ $mins($t['rendered_minutes']) }}</td>
                <td>
                    Regular {{ $mins($t['regular_minutes']) }}
                    @if ($t['overtime_minutes'] > 0) · OT {{ $mins($t['overtime_minutes']) }} @endif
                    @if ($t['late_sessions'] > 0) · {{ $t['late_sessions'] }} late @endif
                </td>
            </tr>
        </tbody>
    </table>
@endif

@include('reports.partials.signatures', ['packet' => $packet, 'user' => $user])

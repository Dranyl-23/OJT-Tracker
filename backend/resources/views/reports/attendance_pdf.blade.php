@php
    $mins = fn (?int $m) => $m === null ? '—' : intdiv($m, 60).'h '.($m % 60).'m';
    $profile = $user->studentProfile;
@endphp
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <title>OJT Attendance Report</title>
    <style>
        * { box-sizing: border-box; }
        body { font-family: DejaVu Sans, Arial, sans-serif; font-size: 11px; color: #0f172a; margin: 24px; }
        h1 { font-size: 18px; margin: 0 0 4px; }
        .muted { color: #64748b; font-size: 10px; margin: 0; }
        .header { display: flex; justify-content: space-between; margin-bottom: 14px; border-bottom: 2px solid #0f172a; padding-bottom: 10px; }
        .summary { width: 100%; border-collapse: collapse; margin: 12px 0 16px; }
        .summary td { border: 1px solid #cbd5e1; padding: 6px 8px; }
        .summary .label { color: #475569; font-size: 9px; text-transform: uppercase; letter-spacing: .04em; }
        .summary .value { font-size: 13px; font-weight: bold; }
        table.rows { width: 100%; border-collapse: collapse; }
        table.rows th { background: #f1f5f9; text-align: left; padding: 5px 6px; border: 1px solid #cbd5e1; font-size: 9px; text-transform: uppercase; letter-spacing: .03em; color: #334155; }
        table.rows td { padding: 5px 6px; border: 1px solid #e2e8f0; }
        table.rows tr:nth-child(even) td { background: #f8fafc; }
        .num { text-align: right; white-space: nowrap; }
        .badge { display: inline-block; padding: 1px 5px; border-radius: 3px; font-size: 9px; border: 1px solid #cbd5e1; }
        .badge-late { background: #fef3c7; border-color: #f59e0b; }
        .badge-corrected { background: #e0f2fe; border-color: #0284c7; }
        .badge-verified { background: #ecfdf5; border-color: #059669; color: #065f46; }
        .verify-box { border: 1px solid #047857; background: #ecfdf5; padding: 7px 10px; margin-top: 12px; font-size: 9.5px; }
        .verify-box strong { color: #065f46; }
        .footer { margin-top: 14px; color: #64748b; font-size: 9px; }
        .empty { padding: 16px; text-align: center; color: #64748b; border: 1px dashed #cbd5e1; }
    </style>
</head>
<body>
    <div class="header">
        <div>
            <h1>OJT Attendance Report</h1>
            <p class="muted">
                @if (! empty($report['term_name'])){{ $report['term_name'] }} · @endif
                {{ $user->name }}@if ($profile && $profile->student_no) · Student No. {{ $profile->student_no }}@endif
                @if ($profile && $profile->school) · {{ $profile->school }}@endif
                @if ($profile && $profile->company) · {{ $profile->company }}@endif
            </p>
        </div>
        <div style="text-align: right;">
            <p class="muted">Period</p>
            <strong>{{ $report['from'] }} to {{ $report['to'] }}</strong>
            <p class="muted">Times shown in {{ $report['timezone'] }}</p>
        </div>
    </div>

    <table class="summary">
        <tr>
            <td><div class="label">Sessions</div><div class="value">{{ $report['totals']['sessions'] }}</div></td>
            <td><div class="label">Rendered</div><div class="value">{{ $mins($report['totals']['rendered_minutes']) }}</div></td>
            <td><div class="label">Regular</div><div class="value">{{ $mins($report['totals']['regular_minutes']) }}</div></td>
            <td><div class="label">Overtime</div><div class="value">{{ $mins($report['totals']['overtime_minutes']) }}</div></td>
            <td><div class="label">Breaks deducted</div><div class="value">{{ $mins($report['totals']['break_minutes']) }}</div></td>
            <td><div class="label">Late sessions</div><div class="value">{{ $report['totals']['late_sessions'] }}</div></td>
            <td><div class="label">Self-corrected</div><div class="value">{{ $report['totals']['self_corrected_sessions'] }}</div></td>
        </tr>
    </table>

    @if (count($report['rows']) === 0)
        <div class="empty">No completed duty sessions fall within this period.</div>
    @else
        <table class="rows">
            <thead>
                <tr>
                    <th>Date</th>
                    <th>Time In</th>
                    <th>Time Out</th>
                    <th class="num">Gross</th>
                    <th class="num">Break</th>
                    <th class="num">Rendered</th>
                    <th class="num">Regular</th>
                    <th class="num">Overtime</th>
                    <th>Flags</th>
                </tr>
            </thead>
            <tbody>
                @foreach ($report['rows'] as $row)
                    <tr>
                        <td>{{ $row['date'] }}</td>
                        <td>{{ $row['time_in'] }}</td>
                        <td>{{ $row['time_out'] }}</td>
                        <td class="num">{{ $row['gross_minutes'] }}m</td>
                        <td class="num">{{ $row['break_minutes'] }}m</td>
                        <td class="num"><strong>{{ $row['rendered_minutes'] }}m</strong></td>
                        <td class="num">{{ $row['regular_minutes'] }}m</td>
                        <td class="num">{{ $row['overtime_minutes'] }}m</td>
                        <td>
                            @if ($row['is_late'])<span class="badge badge-late">Late</span>@endif
                            @if ($row['is_self_corrected'])<span class="badge badge-corrected">Self-corrected</span>@endif
                            @if ($row['verification_status'] === 'verified')
                                <span class="badge badge-verified">Verified</span>
                            @elseif (! $row['is_late'] && ! $row['is_self_corrected'])
                                <span class="badge">Unverified</span>
                            @endif
                        </td>
                    </tr>
                @endforeach
            </tbody>
        </table>
    @endif

    @if (! empty($report['verification']['certificates']))
        <div class="verify-box">
            <strong>Supervisor Digital Sign-Off</strong>
            ({{ $report['verification']['verified_sessions'] }}/{{ $report['verification']['total_sessions'] }} sessions verified):
            @foreach ($report['verification']['certificates'] as $cert)
                {{ $cert['reviewer_name'] }}@if (! empty($cert['reviewer_title'])) ({{ $cert['reviewer_title'] }})@endif
                · Ref {{ $cert['reference_code'] }}@if (! empty($cert['reviewed_at_local'])) · {{ $cert['reviewed_at_local'] }}@endif
                @if (! empty($cert['reviewer_remarks'])) — “{{ $cert['reviewer_remarks'] }}”@endif
                @if (! $loop->last); @endif
            @endforeach
        </div>
    @endif

    <p class="footer">
        Generated {{ $report['generated_at'] }} (UTC). Rendered minutes are calculated by the server in integer minutes using the policy version active at the time of each session.
        Personal (self-reported) records are marked unverified unless a supervisor has approved them. Activity logs are not counted toward duty hours.
    </p>
</body>
</html>

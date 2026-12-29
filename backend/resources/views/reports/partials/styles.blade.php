@php
    $mins = fn (?int $m): string => $m === null ? '—' : intdiv($m, 60).'h '.str_pad((string) ($m % 60), 2, '0', STR_PAD_LEFT).'m';
@endphp
<style>
    @page { margin: 22px 24px 26px; }
    * { box-sizing: border-box; }
    body {
        font-family: DejaVu Sans, Arial, sans-serif;
        font-size: 10px;
        line-height: 1.4;
        color: #0f172a;
        margin: 0;
    }
    .header-table {
        width: 100%;
        border-collapse: collapse;
        border-bottom: 2px solid #0f172a;
        margin-bottom: 10px;
    }
    .header-table td {
        vertical-align: bottom;
        padding-bottom: 8px;
    }
    .doc-eyebrow {
        font-size: 8px;
        text-transform: uppercase;
        letter-spacing: 0.08em;
        color: #c24c1a;
        font-weight: bold;
        margin: 0 0 2px;
    }
    .doc-title {
        font-size: 16px;
        font-weight: bold;
        margin: 0 0 2px;
        color: #0f172a;
    }
    .muted {
        color: #475569;
        font-size: 9px;
        margin: 0;
    }
    .meta-grid {
        width: 100%;
        border-collapse: collapse;
        margin-bottom: 10px;
    }
    .meta-grid td {
        border: 1px solid #cbd5e1;
        padding: 4px 7px;
        width: 25%;
        vertical-align: top;
    }
    .meta-label {
        font-size: 7.5px;
        text-transform: uppercase;
        letter-spacing: 0.05em;
        color: #64748b;
        margin-bottom: 1px;
    }
    .meta-value {
        font-size: 9.5px;
        font-weight: bold;
        color: #0f172a;
    }
    .summary-strip {
        width: 100%;
        border-collapse: collapse;
        margin-bottom: 10px;
    }
    .summary-strip td {
        border: 1px solid #cbd5e1;
        background: #f8fafc;
        padding: 5px 7px;
        width: 20%;
    }
    .summary-strip .meta-value {
        font-size: 11px;
    }
    table.dtr-table {
        width: 100%;
        border-collapse: collapse;
        margin-bottom: 10px;
    }
    table.dtr-table th {
        background: #0f172a;
        color: #ffffff;
        padding: 5px 5px;
        border: 1px solid #0f172a;
        font-size: 8px;
        text-transform: uppercase;
        letter-spacing: 0.04em;
        text-align: left;
    }
    table.dtr-table th.center,
    table.dtr-table td.center {
        text-align: center;
    }
    table.dtr-table th.num,
    table.dtr-table td.num {
        text-align: right;
    }
    table.dtr-table td {
        border: 1px solid #cbd5e1;
        padding: 4px 5px;
        font-size: 9px;
        vertical-align: middle;
    }
    table.dtr-table tr.weekend td {
        background: #f8fafc;
        color: #64748b;
    }
    table.dtr-table tr.totals-row td {
        background: #f1f5f9;
        font-weight: bold;
        color: #0f172a;
        border-top: 2px solid #0f172a;
    }
    .week-card {
        border: 1px solid #cbd5e1;
        margin-bottom: 10px;
        page-break-inside: avoid;
    }
    .week-head {
        width: 100%;
        border-collapse: collapse;
        background: #f1f5f9;
        border-bottom: 1px solid #cbd5e1;
    }
    .week-head td {
        padding: 5px 8px;
        font-size: 9.5px;
        font-weight: bold;
    }
    table.narrative-table {
        width: 100%;
        border-collapse: collapse;
    }
    table.narrative-table th {
        background: #f8fafc;
        padding: 4px 7px;
        border-bottom: 1px solid #e2e8f0;
        font-size: 8px;
        text-transform: uppercase;
        letter-spacing: 0.04em;
        color: #475569;
        text-align: left;
    }
    table.narrative-table td {
        padding: 5px 7px;
        border-bottom: 1px solid #e2e8f0;
        vertical-align: top;
        font-size: 9px;
    }
    table.narrative-table tr:last-child td {
        border-bottom: none;
    }
    .entry-title {
        font-weight: bold;
        color: #0f172a;
        margin-bottom: 1px;
    }
    .entry-desc {
        color: #334155;
        white-space: pre-line;
    }
    .sign-block {
        margin-top: 14px;
        page-break-inside: avoid;
    }
    .verify-stamp {
        border: 1px solid #047857;
        background: #ecfdf5;
        padding: 7px 9px;
        margin-bottom: 12px;
        page-break-inside: avoid;
    }
    .verify-stamp.partial {
        border-color: #d97706;
        background: #fffbeb;
    }
    .verify-stamp-head {
        font-size: 8.5px;
        font-weight: bold;
        text-transform: uppercase;
        letter-spacing: 0.06em;
        color: #065f46;
        margin: 0 0 3px;
    }
    .verify-stamp.partial .verify-stamp-head {
        color: #92400e;
    }
    .verify-stamp-meta {
        font-size: 8.5px;
        color: #0f172a;
        margin: 0;
        line-height: 1.45;
    }
    .verify-stamp-remarks {
        font-size: 8.5px;
        color: #334155;
        margin: 4px 0 0;
        font-style: italic;
    }
    .cert-text {
        font-size: 8.5px;
        color: #334155;
        margin: 0 0 18px;
        line-height: 1.45;
    }
    .sign-grid {
        width: 100%;
        border-collapse: collapse;
    }
    .sign-grid td {
        width: 46%;
        vertical-align: top;
    }
    .sign-grid td.spacer {
        width: 8%;
    }
    .sign-line {
        border-top: 1px solid #0f172a;
        padding-top: 3px;
        font-size: 9.5px;
        font-weight: bold;
        text-align: center;
    }
    .sign-role {
        font-size: 8px;
        color: #475569;
        text-align: center;
        margin-top: 1px;
    }
    .footnote {
        margin-top: 10px;
        font-size: 8px;
        color: #64748b;
        border-top: 1px solid #e2e8f0;
        padding-top: 6px;
    }
    .empty-box {
        border: 1px dashed #cbd5e1;
        padding: 16px;
        text-align: center;
        color: #64748b;
        font-size: 9.5px;
        margin-bottom: 10px;
    }
    .page-break {
        page-break-before: always;
    }
</style>

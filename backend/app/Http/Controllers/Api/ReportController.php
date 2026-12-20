<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\User;
use App\Services\AttendanceReportService;
use App\Services\AuditLogService;
use App\Services\OjtTermService;
use Barryvdh\DomPDF\Facade\Pdf;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Validation\Rule;
use Symfony\Component\HttpFoundation\StreamedResponse;

class ReportController extends Controller
{
    public function __construct(
        private readonly AttendanceReportService $reports,
        private readonly AuditLogService $audit,
        private readonly OjtTermService $terms,
    ) {}

    public function summary(Request $request): JsonResponse
    {
        [$from, $to] = $this->validatedRange($request);
        /** @var User $user */
        $user = $request->user();
        $term = $this->terms->resolveForRead($user, $request);

        return response()->json([
            'data' => $this->reports->summary($user, $from, $to, $term),
        ]);
    }

    public function export(Request $request): StreamedResponse|Response
    {
        $request->validate([
            'format' => ['required', 'string', 'in:csv,pdf'],
            'template' => ['nullable', 'string', Rule::in(AttendanceReportService::PDF_TEMPLATES)],
        ]);
        [$from, $to] = $this->validatedRange($request);

        /** @var User $user */
        $user = $request->user();
        $term = $this->terms->resolveForRead($user, $request);
        $format = $request->string('format')->toString();
        $template = $request->string('template')->toString() ?: AttendanceReportService::TEMPLATE_STANDARD;

        if ($format === 'csv') {
            $report = $this->reports->summary($user, $from, $to, $term);
            $this->audit->log($user, 'reports.exported', null, null, [
                'term_id' => $term?->id,
                'format' => $format,
                'template' => AttendanceReportService::TEMPLATE_STANDARD,
                'from' => $from,
                'to' => $to,
                'sessions' => $report['totals']['sessions'],
            ]);

            return $this->csvDownload($report, "ojt-attendance-report-{$from}-to-{$to}");
        }

        $user->load('studentProfile');

        if ($template === AttendanceReportService::TEMPLATE_STANDARD) {
            $report = $this->reports->summary($user, $from, $to, $term);
            $this->audit->log($user, 'reports.exported', null, null, [
                'term_id' => $term?->id,
                'format' => $format,
                'template' => $template,
                'from' => $from,
                'to' => $to,
                'sessions' => $report['totals']['sessions'],
            ]);

            $pdf = Pdf::loadView('reports.attendance_pdf', [
                'report' => $report,
                'user' => $user,
            ])->setPaper('a4', 'landscape');

            return $pdf->download("ojt-attendance-report-{$from}-to-{$to}.pdf");
        }

        $packet = $this->reports->documentPacket($user, $from, $to, $term);
        $this->audit->log($user, 'reports.exported', null, null, [
            'term_id' => $term?->id,
            'format' => $format,
            'template' => $template,
            'from' => $from,
            'to' => $to,
            'sessions' => $packet['totals']['sessions'],
            'activities' => $packet['totals']['activities_logged'],
        ]);

        [$view, $prefix] = match ($template) {
            AttendanceReportService::TEMPLATE_PH_DTR => ['reports.ph_dtr_pdf', 'ojt-ph-dtr'],
            AttendanceReportService::TEMPLATE_NARRATIVE => ['reports.narrative_pdf', 'ojt-weekly-narrative'],
            default => ['reports.combined_pdf', 'ojt-dtr-and-narrative'],
        };

        $pdf = Pdf::loadView($view, [
            'packet' => $packet,
            'user' => $user,
        ])->setPaper('a4', 'portrait');

        return $pdf->download("{$prefix}-{$from}-to-{$to}.pdf");
    }

    /**
     * @return array{0: string, 1: string}
     */
    private function validatedRange(Request $request): array
    {
        $validated = $request->validate([
            'from' => ['required', 'date_format:Y-m-d'],
            'to' => ['required', 'date_format:Y-m-d', 'after_or_equal:from'],
        ]);

        return [$validated['from'], $validated['to']];
    }

    /**
     * @param  array<string, mixed>  $report
     */
    private function csvDownload(array $report, string $filename): StreamedResponse
    {
        return response()->streamDownload(function () use ($report) {
            $out = fopen('php://output', 'w');

            // UTF-8 BOM so Excel opens the CSV with correct encoding.
            fwrite($out, "\xEF\xBB\xBF");

            fputcsv($out, ['Date', 'Time In', 'Time Out', 'Gross (min)', 'Break (min)', 'Rendered (min)', 'Regular (min)', 'Overtime (min)', 'Late', 'Self-corrected', 'Verification']);

            foreach ($report['rows'] as $row) {
                fputcsv($out, [
                    $row['date'],
                    $row['time_in'],
                    $row['time_out'],
                    $row['gross_minutes'],
                    $row['break_minutes'],
                    $row['rendered_minutes'],
                    $row['regular_minutes'],
                    $row['overtime_minutes'],
                    $row['is_late'] ? 'Yes' : 'No',
                    $row['is_self_corrected'] ? 'Yes' : 'No',
                    $row['verification_status'],
                ]);
            }

            fputcsv($out, []);
            fputcsv($out, ['Totals', '', '', $report['totals']['gross_minutes'], $report['totals']['break_minutes'], $report['totals']['rendered_minutes'], $report['totals']['regular_minutes'], $report['totals']['overtime_minutes'], $report['totals']['late_sessions'].' late', $report['totals']['self_corrected_sessions'].' self-corrected', '']);

            fclose($out);
        }, $filename.'.csv', [
            'Content-Type' => 'text/csv; charset=UTF-8',
        ]);
    }
}

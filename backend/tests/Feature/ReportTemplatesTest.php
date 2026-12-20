<?php

namespace Tests\Feature;

use App\Models\ActivityLog;
use App\Models\AttendanceBreak;
use App\Models\AttendanceRecord;
use App\Models\AuditLog;
use App\Models\CalendarOverride;
use App\Models\OjtTerm;
use App\Models\StudentProfile;
use App\Services\AttendanceReportService;
use App\Services\OjtPolicyService;
use App\Services\OjtTermService;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class ReportTemplatesTest extends TestCase
{
    use RefreshDatabase;

    public function test_report_export_validates_template_parameter(): void
    {
        $this->actingAsStudent();

        $this->getJson('/api/reports/export?format=pdf&template=custom_bogus&from=2026-01-01&to=2026-01-15')
            ->assertStatus(422)
            ->assertJsonValidationErrors(['template']);
    }

    public function test_document_packet_splits_am_pm_honestly_and_groups_weekly_narratives(): void
    {
        $user = $this->actingAsStudent([
            'name' => 'Maria Clara',
        ]);

        StudentProfile::create([
            'user_id' => $user->id,
            'student_no' => '2026-00421',
            'school' => 'State University',
            'course' => 'BSIT',
            'company' => 'Acme Systems',
            'supervisor_name' => 'Engr. Jose Rizal',
            'contact_number' => '+639171234567',
        ]);

        $policies = app(OjtPolicyService::class);
        $term = app(OjtTermService::class)->activeFor($user);

        $manualPolicy = $policies->saveVersion($user, $this->policyPayload([
            'break_policy' => 'manual',
            'fixed_break_minutes' => 0,
        ]), $term)['policy'];

        // Day 1 (Mon 2026-01-05): Two sessions (morning + afternoon)
        AttendanceRecord::create([
            'user_id' => $user->id,
            'ojt_term_id' => $term->id,
            'ojt_policy_id' => $manualPolicy->id,
            'attendance_date' => '2026-01-05',
            'time_in_at' => CarbonImmutable::parse('2026-01-05 08:00:00', 'Asia/Manila')->utc(),
            'time_out_at' => CarbonImmutable::parse('2026-01-05 12:00:00', 'Asia/Manila')->utc(),
            'status' => AttendanceRecord::STATUS_COMPLETED,
            'gross_minutes' => 240,
            'break_minutes' => 0,
            'net_minutes' => 240,
            'rendered_minutes' => 240,
            'regular_minutes' => 240,
            'overtime_minutes' => 0,
            'is_late' => false,
            'is_self_corrected' => false,
            'verification_status' => 'unverified',
        ]);
        $pmRecord = AttendanceRecord::create([
            'user_id' => $user->id,
            'ojt_term_id' => $term->id,
            'ojt_policy_id' => $manualPolicy->id,
            'attendance_date' => '2026-01-05',
            'time_in_at' => CarbonImmutable::parse('2026-01-05 13:00:00', 'Asia/Manila')->utc(),
            'time_out_at' => CarbonImmutable::parse('2026-01-05 17:00:00', 'Asia/Manila')->utc(),
            'status' => AttendanceRecord::STATUS_COMPLETED,
            'gross_minutes' => 240,
            'break_minutes' => 0,
            'net_minutes' => 240,
            'rendered_minutes' => 240,
            'regular_minutes' => 240,
            'overtime_minutes' => 0,
            'is_late' => false,
            'is_self_corrected' => false,
            'verification_status' => 'unverified',
        ]);

        // Day 2 (Tue 2026-01-06): Single session with recorded manual lunch break
        $day2 = AttendanceRecord::create([
            'user_id' => $user->id,
            'ojt_term_id' => $term->id,
            'ojt_policy_id' => $manualPolicy->id,
            'attendance_date' => '2026-01-06',
            'time_in_at' => CarbonImmutable::parse('2026-01-06 08:00:00', 'Asia/Manila')->utc(),
            'time_out_at' => CarbonImmutable::parse('2026-01-06 17:00:00', 'Asia/Manila')->utc(),
            'status' => AttendanceRecord::STATUS_COMPLETED,
            'gross_minutes' => 540,
            'break_minutes' => 60,
            'net_minutes' => 480,
            'rendered_minutes' => 480,
            'regular_minutes' => 480,
            'overtime_minutes' => 0,
            'is_late' => false,
            'is_self_corrected' => false,
            'verification_status' => 'unverified',
        ]);
        AttendanceBreak::create([
            'attendance_record_id' => $day2->id,
            'break_start_at' => CarbonImmutable::parse('2026-01-06 12:00:00', 'Asia/Manila')->utc(),
            'break_end_at' => CarbonImmutable::parse('2026-01-06 13:00:00', 'Asia/Manila')->utc(),
        ]);

        // Day 3 (Wed 2026-01-07): Single fixed-break shift without fabricated lunch timestamps
        $fixedPolicy = $policies->saveVersion($user, $this->policyPayload([
            'break_policy' => 'fixed',
            'fixed_break_minutes' => 60,
        ]), $term)['policy'];

        AttendanceRecord::create([
            'user_id' => $user->id,
            'ojt_term_id' => $term->id,
            'ojt_policy_id' => $fixedPolicy->id,
            'attendance_date' => '2026-01-07',
            'time_in_at' => CarbonImmutable::parse('2026-01-07 08:00:00', 'Asia/Manila')->utc(),
            'time_out_at' => CarbonImmutable::parse('2026-01-07 17:00:00', 'Asia/Manila')->utc(),
            'status' => AttendanceRecord::STATUS_COMPLETED,
            'gross_minutes' => 540,
            'break_minutes' => 60,
            'net_minutes' => 480,
            'rendered_minutes' => 480,
            'regular_minutes' => 480,
            'overtime_minutes' => 0,
            'is_late' => true,
            'is_self_corrected' => true,
            'verification_status' => 'unverified',
        ]);

        // Day 4 (Thu 2026-01-08): Holiday override
        CalendarOverride::create([
            'user_id' => $user->id,
            'ojt_term_id' => $term->id,
            'override_date' => '2026-01-08',
            'type' => CalendarOverride::TYPE_HOLIDAY,
            'label' => 'City Foundation Day',
        ]);

        // Open session must remain excluded
        AttendanceRecord::create([
            'user_id' => $user->id,
            'ojt_term_id' => $term->id,
            'ojt_policy_id' => $fixedPolicy->id,
            'attendance_date' => '2026-01-09',
            'time_in_at' => CarbonImmutable::parse('2026-01-09 08:00:00', 'Asia/Manila')->utc(),
            'status' => AttendanceRecord::STATUS_OPEN,
            'verification_status' => 'unverified',
        ]);

        // Activity logs across 2 ISO weeks + 1 isolated other-term entry
        ActivityLog::create([
            'user_id' => $user->id,
            'ojt_term_id' => $term->id,
            'attendance_record_id' => $pmRecord->id,
            'log_date' => '2026-01-05',
            'title' => 'Set up workstation and database',
            'description' => 'Configured local MySQL and verified migrations.',
            'duration_minutes' => 180,
        ]);
        ActivityLog::create([
            'user_id' => $user->id,
            'ojt_term_id' => $term->id,
            'log_date' => '2026-01-12',
            'title' => 'Drafted API documentation',
            'description' => 'Documented reporting endpoints.',
            'duration_minutes' => 120,
        ]);

        $otherTerm = OjtTerm::create([
            'user_id' => $user->id,
            'name' => 'Practicum 2',
            'archived_at' => now(),
            'is_active' => false,
        ]);
        ActivityLog::create([
            'user_id' => $user->id,
            'ojt_term_id' => $otherTerm->id,
            'log_date' => '2026-01-06',
            'title' => 'Should stay isolated in Term 2',
            'description' => 'Must not appear in Term 1 packet.',
        ]);

        $packet = app(AttendanceReportService::class)->documentPacket($user, '2026-01-01', '2026-01-15', $term);

        $this->assertSame('1st Half Cutoff (1–15 Jan 2026)', $packet['cutoff_label']);
        $this->assertSame(15, count($packet['dtr_days']));
        $this->assertSame(3, $packet['totals']['days_present']);
        $this->assertSame(4, $packet['totals']['sessions']);
        $this->assertSame(1440, $packet['totals']['rendered_minutes']);
        $this->assertSame(2, $packet['totals']['activities_logged']);

        $byDate = collect($packet['dtr_days'])->keyBy('date');

        $this->assertSame('08:00 AM', $byDate['2026-01-05']['am_in']);
        $this->assertSame('12:00 PM', $byDate['2026-01-05']['am_out']);
        $this->assertSame('01:00 PM', $byDate['2026-01-05']['pm_in']);
        $this->assertSame('05:00 PM', $byDate['2026-01-05']['pm_out']);
        $this->assertSame(480, $byDate['2026-01-05']['rendered_minutes']);

        $this->assertSame('08:00 AM', $byDate['2026-01-06']['am_in']);
        $this->assertSame('12:00 PM', $byDate['2026-01-06']['am_out']);
        $this->assertSame('01:00 PM', $byDate['2026-01-06']['pm_in']);
        $this->assertSame('05:00 PM', $byDate['2026-01-06']['pm_out']);

        $this->assertSame('08:00 AM', $byDate['2026-01-07']['am_in']);
        $this->assertSame('—', $byDate['2026-01-07']['am_out']);
        $this->assertSame('—', $byDate['2026-01-07']['pm_in']);
        $this->assertSame('05:00 PM', $byDate['2026-01-07']['pm_out']);
        $this->assertStringContainsString('60m break deducted', $byDate['2026-01-07']['remarks']);
        $this->assertStringContainsString('Late', $byDate['2026-01-07']['remarks']);
        $this->assertStringContainsString('Self-corrected (Unverified)', $byDate['2026-01-07']['remarks']);

        $this->assertStringContainsString('Holiday: City Foundation Day', $byDate['2026-01-08']['remarks']);

        $this->assertSame(2, $packet['narrative_totals']['weeks']);
        $this->assertSame(2, $packet['narrative_totals']['entries']);
        $this->assertSame(300, $packet['narrative_totals']['informative_minutes']);
        $this->assertSame(1440, $packet['narrative_weeks'][0]['rendered_minutes']);
        $this->assertSame(240, $packet['narrative_weeks'][0]['entries'][0]['linked_session_minutes']);
        $this->assertSame('Drafted API documentation', $packet['narrative_weeks'][1]['entries'][0]['title']);
    }

    public function test_ph_dtr_narrative_and_combined_pdf_exports_render_pdfs_and_record_template_in_audit(): void
    {
        $user = $this->actingAsStudent();
        $term = app(OjtTermService::class)->activeFor($user);
        $policy = app(OjtPolicyService::class)->activeFor($user, $term);

        AttendanceRecord::create([
            'user_id' => $user->id,
            'ojt_term_id' => $term->id,
            'ojt_policy_id' => $policy->id,
            'attendance_date' => '2026-01-16',
            'time_in_at' => CarbonImmutable::parse('2026-01-16 08:00:00', 'Asia/Manila')->utc(),
            'time_out_at' => CarbonImmutable::parse('2026-01-16 17:00:00', 'Asia/Manila')->utc(),
            'status' => AttendanceRecord::STATUS_COMPLETED,
            'gross_minutes' => 540,
            'break_minutes' => 60,
            'net_minutes' => 480,
            'rendered_minutes' => 480,
            'regular_minutes' => 480,
            'overtime_minutes' => 0,
            'verification_status' => 'unverified',
        ]);

        ActivityLog::create([
            'user_id' => $user->id,
            'ojt_term_id' => $term->id,
            'log_date' => '2026-01-16',
            'title' => 'Supported onboarding sprint',
            'description' => 'Reviewed test coverage and deployed checklist.',
            'duration_minutes' => 90,
        ]);

        $cases = [
            'ph_dtr' => 'ojt-ph-dtr-2026-01-16-to-2026-01-31.pdf',
            'narrative' => 'ojt-weekly-narrative-2026-01-16-to-2026-01-31.pdf',
            'combined' => 'ojt-dtr-and-narrative-2026-01-16-to-2026-01-31.pdf',
        ];

        foreach ($cases as $template => $expectedFilename) {
            $response = $this->getJson("/api/reports/export?format=pdf&template={$template}&from=2026-01-16&to=2026-01-31")
                ->assertOk();

            $this->assertStringContainsString('application/pdf', (string) $response->headers->get('content-type'));
            $this->assertStringContainsString($expectedFilename, (string) $response->headers->get('content-disposition'));
            $this->assertStringStartsWith('%PDF', (string) $response->getContent());
        }

        // Empty range also renders cleanly across PH DTR / narrative templates without template errors.
        $this->getJson('/api/reports/export?format=pdf&template=combined&from=2026-02-01&to=2026-02-15')
            ->assertOk()
            ->assertHeader('content-type', 'application/pdf');

        $templatesAudited = AuditLog::query()
            ->where('user_id', $user->id)
            ->where('action', 'reports.exported')
            ->orderBy('id')
            ->get()
            ->map(fn (AuditLog $row) => $row->after['template'] ?? null)
            ->all();

        $this->assertSame(['ph_dtr', 'narrative', 'combined', 'combined'], $templatesAudited);
    }
}

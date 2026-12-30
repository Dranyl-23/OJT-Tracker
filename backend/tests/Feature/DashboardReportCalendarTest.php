<?php

namespace Tests\Feature;

use App\Models\AuditLog;
use App\Services\AttendanceReportService;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class DashboardReportCalendarTest extends TestCase
{
    use RefreshDatabase;

    private function completeSession(string $inUtc, string $outUtc): int
    {
        $this->setNow($inUtc);
        $id = $this->postJson('/api/attendance/time-in')->assertCreated()->json('data.id');

        $this->setNow($outUtc);
        $this->postJson('/api/attendance/time-out')->assertOk();

        return $id;
    }

    /**
     * Dataset used by report tests.
     * - Jan 3: completed, rendered 60 (outside the default report range)
     * - Jan 5: completed under policy v1, then self-corrected to 09:00–12:00 Manila = 180 gross → 120 rendered
     * - Jan 10: completed under policy v2 (shift 09:00–17:00, grace 0), timed in 09:05 → late; 205 gross → 145 rendered
     * - Jan 12: still open (must never appear in reports)
     * - Activities on Jan 5, Jan 10 (inside default range) and Jan 20 (outside)
     *
     * @return array{jan5: int, jan10: int, jan12: int}
     */
    private function seedReportDataset(): array
    {
        $this->actingAsStudent();

        $this->completeSession('2026-01-03 01:00:00', '2026-01-03 03:00:00');

        $jan5 = $this->completeSession('2026-01-05 01:00:00', '2026-01-05 03:30:00');

        $this->putJson('/api/settings', $this->payloadFromActive([
            'shift_start' => '09:00',
            'shift_end' => '17:00',
            'grace_minutes' => 0,
        ]))->assertOk()->assertJsonPath('data.active.version', 2);

        $jan10 = $this->completeSession('2026-01-10 01:05:00', '2026-01-10 04:30:00');

        $correctionId = $this->postJson("/api/attendance/{$jan5}/corrections", [
            'time_in_at' => '2026-01-05T01:00:00Z',
            'time_out_at' => '2026-01-05T04:00:00Z',
            'reason' => 'I forgot to time out before the meeting started.',
        ])->assertCreated()->json('data.id');

        $this->postJson("/api/corrections/{$correctionId}/apply")->assertOk();

        foreach ([
            ['log_date' => '2026-01-05', 'title' => 'Orientation day notes'],
            ['log_date' => '2026-01-10', 'title' => 'Deployed staging build'],
            ['log_date' => '2026-01-20', 'title' => 'Outside the report range'],
        ] as $activity) {
            $this->postJson('/api/activities', $activity)->assertCreated();
        }

        $this->setNow('2026-01-12 01:00:00');
        $jan12 = $this->postJson('/api/attendance/time-in')->assertCreated()->json('data.id');

        return compact('jan5', 'jan10', 'jan12');
    }

    public function test_dashboard_empty_state_for_a_new_user(): void
    {
        $this->actingAsStudent();
        $this->setNow('2026-01-05 02:00:00'); // 10:00 Asia/Manila

        $response = $this->getJson('/api/dashboard')->assertOk();

        $response->assertJsonPath('data.policy.version', 1)
            ->assertJsonPath('data.policy.timezone', 'Asia/Manila')
            ->assertJsonPath('data.active_session', null)
            ->assertJsonPath('data.progress.required_minutes', 486 * 60)
            ->assertJsonPath('data.progress.rendered_minutes', 0)
            ->assertJsonPath('data.progress.remaining_minutes', 486 * 60)
            ->assertJsonPath('data.progress.excess_minutes', 0)
            ->assertJsonPath('data.progress.regular_minutes', 0)
            ->assertJsonPath('data.progress.overtime_minutes', 0)
            ->assertJsonPath('data.progress.gross_minutes', 0)
            ->assertJsonPath('data.progress.break_minutes', 0)
            ->assertJsonPath('data.progress.net_minutes', 0)
            ->assertJsonPath('data.progress.sessions', 0)
            ->assertJsonPath('data.progress.late_sessions', 0)
            ->assertJsonPath('data.progress.self_corrected_sessions', 0)
            ->assertJsonPath('data.estimate.available', false)
            ->assertJsonPath('data.estimate.already_met', false)
            ->assertJsonPath('data.estimate.projected_date', null)
            ->assertJsonPath('data.today.date', '2026-01-05')
            ->assertJsonPath('data.today.rendered_minutes', 0)
            ->assertJsonPath('data.today.sessions', 0)
            ->assertJsonPath('data.recent_records', [])
            ->assertJsonPath('data.recent_activities', []);

        $this->assertEquals(0, $response->json('data.progress.progress_percent'));
        $this->assertStringContainsString('Settings', $response->json('data.estimate.reason'));
    }

    public function test_dashboard_aggregates_completed_sessions_only_and_counts_today(): void
    {
        $this->actingAsStudent();

        // Jan 5: 09:00–11:30 Manila → 150 gross → 90 rendered.
        $this->completeSession('2026-01-05 01:00:00', '2026-01-05 03:30:00');

        // Jan 6: 09:00–17:00 Manila → 480 gross → 420 rendered.
        $this->completeSession('2026-01-06 01:00:00', '2026-01-06 09:00:00');

        // Jan 6: second session, still open.
        $this->setNow('2026-01-06 10:00:00');
        $openId = $this->postJson('/api/attendance/time-in')->assertCreated()->json('data.id');

        // Six activities so we can verify the recent list is limited and ordered.
        for ($day = 1; $day <= 6; $day++) {
            $this->postJson('/api/activities', [
                'log_date' => sprintf('2026-01-%02d', $day),
                'title' => "Activity Jan {$day}",
            ])->assertCreated();
        }

        // Jan 7, 10:00 Manila.
        $this->setNow('2026-01-07 02:00:00');

        $response = $this->getJson('/api/dashboard')->assertOk();
        $data = $response->json('data');

        $this->assertSame(1, $data['policy']['version']);
        $this->assertSame($openId, $data['active_session']['id']);
        $this->assertSame('open', $data['active_session']['status']);

        $this->assertSame(2, $data['progress']['sessions']);
        $this->assertSame(630, $data['progress']['gross_minutes']);
        $this->assertSame(120, $data['progress']['break_minutes']);
        $this->assertSame(510, $data['progress']['net_minutes']);
        $this->assertSame(510, $data['progress']['rendered_minutes']);
        $this->assertSame(510, $data['progress']['regular_minutes']);
        $this->assertSame(0, $data['progress']['overtime_minutes']);
        $this->assertSame(486 * 60, $data['progress']['required_minutes']);
        $this->assertSame(486 * 60 - 510, $data['progress']['remaining_minutes']);
        $this->assertSame(0, $data['progress']['excess_minutes']);
        $this->assertSame(0, $data['progress']['late_sessions']);
        $this->assertSame(0, $data['progress']['self_corrected_sessions']);
        $this->assertEqualsWithDelta(1.7, $data['progress']['progress_percent'], 0.0001);

        // Today (Jan 7) has no completed sessions; the open Jan 6 session is not counted.
        $this->assertSame('2026-01-07', $data['today']['date']);
        $this->assertSame(0, $data['today']['rendered_minutes']);
        $this->assertSame(0, $data['today']['sessions']);

        // Recent records: open one first, then completed (newest first).
        $this->assertCount(3, $data['recent_records']);
        $this->assertSame($openId, $data['recent_records'][0]['id']);
        $this->assertSame('open', $data['recent_records'][0]['status']);
        $this->assertNull($data['recent_records'][0]['time_out_at']);
        $this->assertSame(420, $data['recent_records'][1]['rendered_minutes']);
        $this->assertSame(90, $data['recent_records'][2]['rendered_minutes']);

        // Recent activities: max 5, newest date first.
        $this->assertCount(5, $data['recent_activities']);
        $this->assertSame('Activity Jan 6', $data['recent_activities'][0]['title']);
        $this->assertSame('Activity Jan 2', $data['recent_activities'][4]['title']);

        // Raising the active requirement to 300 minutes flips the progress to complete with excess.
        $this->putJson('/api/settings', $this->payloadFromActive([
            'required_minutes' => 300,
            'shift_start' => '09:00',
            'shift_end' => '17:00',
        ]))->assertOk()->assertJsonPath('data.active.version', 2);

        $after = $this->getJson('/api/dashboard')->assertOk()->json('data');

        $this->assertSame(2, $after['policy']['version']);
        $this->assertSame(300, $after['progress']['required_minutes']);
        $this->assertSame(510, $after['progress']['rendered_minutes']);
        $this->assertSame(0, $after['progress']['remaining_minutes']);
        $this->assertSame(210, $after['progress']['excess_minutes']);
        $this->assertEquals(100, $after['progress']['progress_percent']);
        $this->assertTrue($after['estimate']['available']);
        $this->assertTrue($after['estimate']['already_met']);
        $this->assertNull($after['estimate']['projected_date']);
        $this->assertSame(0, $after['estimate']['workdays_needed']);

        // Changing the requirement never rewrote stored session minutes.
        $this->assertSame(510, $after['progress']['rendered_minutes']);
        $this->assertSame(420, $after['recent_records'][1]['rendered_minutes']);
    }

    public function test_dashboard_estimates_completion_date_from_active_shift_schedule(): void
    {
        $this->actingAsStudent();

        // 510 rendered minutes total → remaining 28,650 of 29,160.
        $this->completeSession('2026-01-05 01:00:00', '2026-01-05 03:30:00');
        $this->completeSession('2026-01-06 01:00:00', '2026-01-06 09:00:00');

        // Wednesday Jan 7, 10:00 Manila.
        $this->setNow('2026-01-07 02:00:00');

        $this->putJson('/api/settings', $this->payloadFromActive([
            'shift_start' => '09:00',
            'shift_end' => '17:00',
            'workdays' => [1, 2, 3, 4, 5],
            'break_policy' => 'fixed',
            'fixed_break_minutes' => 60,
            'breaks_deductible' => true,
        ]))->assertOk()->assertJsonPath('data.active.version', 2);

        $data = $this->getJson('/api/dashboard')->assertOk()->json('data');
        $estimate = $data['estimate'];

        // 420 countable minutes per day; ceil(28650 / 420) = 69 workdays starting Thu Jan 8 → Tue Apr 14, 2026.
        $this->assertTrue($estimate['available']);
        $this->assertFalse($estimate['already_met']);
        $this->assertSame(420, $estimate['minutes_per_day']);
        $this->assertSame(69, $estimate['workdays_needed']);
        $this->assertSame('2026-04-14', $estimate['projected_date']);
        $this->assertCount(4, $estimate['assumptions']);
        $this->assertStringContainsString('policy version v2', $estimate['assumptions'][2]);
    }

    public function test_prior_rendered_minutes_counts_toward_progress_and_estimate_without_inflating_period_reports(): void
    {
        $student = $this->actingAsStudent();

        // Wed Jan 7, 10:00 Manila.
        $this->setNow('2026-01-07 02:00:00');

        // 20h required (1200m), 7h prior (420m), 09:00-17:00 fixed 60m break = 420m/day.
        $this->putJson('/api/settings', $this->payloadFromActive([
            'required_minutes' => 1200,
            'prior_rendered_minutes' => 420,
            'shift_start' => '09:00',
            'shift_end' => '17:00',
            'workdays' => [1, 2, 3, 4, 5],
            'break_policy' => 'fixed',
            'fixed_break_minutes' => 60,
            'breaks_deductible' => true,
        ]))->assertOk();

        // One logged session on Jan 6: 09:00-16:00 Manila = 420 gross - 60 fixed break = 360 logged rendered.
        $this->completeSession('2026-01-06 01:00:00', '2026-01-06 08:00:00');

        $this->setNow('2026-01-07 02:00:00');

        $dashboard = $this->getJson('/api/dashboard')->assertOk()->json('data');

        // Progress combines 420 prior + 360 logged = 780 rendered, 420 remaining (1 workday -> Thu Jan 8).
        $this->assertSame(1200, $dashboard['progress']['required_minutes']);
        $this->assertSame(420, $dashboard['progress']['prior_rendered_minutes']);
        $this->assertSame(360, $dashboard['progress']['logged_rendered_minutes']);
        $this->assertSame(780, $dashboard['progress']['rendered_minutes']);
        $this->assertSame(420, $dashboard['progress']['remaining_minutes']);
        $this->assertSame(0, $dashboard['progress']['excess_minutes']);
        $this->assertEquals(65.0, $dashboard['progress']['progress_percent']);
        $this->assertSame(1, $dashboard['progress']['sessions']);
        $this->assertSame(1, $dashboard['estimate']['workdays_needed']);
        $this->assertSame('2026-01-08', $dashboard['estimate']['projected_date']);
        $this->assertStringContainsString('7h of prior carried-over hours', $dashboard['estimate']['assumptions'][4]);

        // Period report totals strictly reflect logged sessions within [from, to], never inflated by prior hours.
        $this->getJson('/api/reports/summary?from=2026-01-01&to=2026-01-15')
            ->assertOk()
            ->assertJsonPath('data.totals.rendered_minutes', 360)
            ->assertJsonPath('data.totals.sessions', 1);

        // PH DTR packet keeps period total at 360 while reporting transparent cumulative term progress of 780.
        $packet = app(AttendanceReportService::class)->documentPacket($student, '2026-01-01', '2026-01-15');
        $this->assertSame(360, $packet['totals']['rendered_minutes']);
        $this->assertSame(420, $packet['prior_rendered_minutes']);
        $this->assertSame(360, $packet['logged_cumulative_minutes']);
        $this->assertSame(780, $packet['cumulative_rendered_minutes']);

        // PH DTR PDF renders cleanly with prior hours included in cumulative header.
        $this->get('/api/reports/export?format=pdf&template=ph_dtr&from=2026-01-01&to=2026-01-15')
            ->assertOk()
            ->assertHeader('content-type', 'application/pdf');

        // Prior + logged meeting or exceeding required hours sets remaining=0, excess>0, already_met=true.
        $this->putJson('/api/settings', $this->payloadFromActive([
            'prior_rendered_minutes' => 1000,
        ]))->assertOk();

        $met = $this->getJson('/api/dashboard')->assertOk()->json('data');
        $this->assertSame(1360, $met['progress']['rendered_minutes']);
        $this->assertSame(0, $met['progress']['remaining_minutes']);
        $this->assertSame(160, $met['progress']['excess_minutes']);
        $this->assertTrue($met['estimate']['already_met']);
    }

    public function test_calendar_groups_attendance_by_business_date_and_month(): void
    {
        $this->actingAsStudent();

        // Jan 5: 90 rendered.
        $this->completeSession('2026-01-05 01:00:00', '2026-01-05 03:30:00');

        // Jan 10: 150 rendered.
        $this->completeSession('2026-01-10 01:00:00', '2026-01-10 04:30:00');

        // Jan 12: 60 gross − 60 break = 0 rendered.
        $this->completeSession('2026-01-12 01:00:00', '2026-01-12 02:00:00');

        // Jan 15: two sessions → 0 + 120 rendered.
        $this->completeSession('2026-01-15 01:00:00', '2026-01-15 02:00:00');
        $secondJan15 = $this->completeSession('2026-01-15 03:00:00', '2026-01-15 06:00:00');

        // Feb 2: still open.
        $this->setNow('2026-02-02 01:00:00');
        $openId = $this->postJson('/api/attendance/time-in')->assertCreated()->json('data.id');

        $january = $this->getJson('/api/calendar?month=2026-01')->assertOk();
        $january->assertJsonPath('data.month', '2026-01');

        $days = $january->json('data.days');
        $this->assertSame(['2026-01-05', '2026-01-10', '2026-01-12', '2026-01-15'], array_keys($days));

        $this->assertSame(90, $days['2026-01-05']['rendered_minutes']);
        $this->assertSame(1, $days['2026-01-05']['sessions']);
        $this->assertCount(1, $days['2026-01-05']['records']);
        $record = $days['2026-01-05']['records'][0];
        $this->assertSame('completed', $record['status']);
        $this->assertSame($this->timestamp('2026-01-05 01:00:00'), $this->timestamp($record['time_in_at']));
        $this->assertSame($this->timestamp('2026-01-05 03:30:00'), $this->timestamp($record['time_out_at']));
        $this->assertSame(90, $record['rendered_minutes']);
        $this->assertFalse($record['is_late']);
        $this->assertFalse($record['is_self_corrected']);
        $this->assertSame('unverified', $record['verification_status']);

        $this->assertSame(150, $days['2026-01-10']['rendered_minutes']);
        $this->assertSame(0, $days['2026-01-12']['rendered_minutes']);
        $this->assertSame(1, $days['2026-01-12']['sessions']);

        $this->assertSame(120, $days['2026-01-15']['rendered_minutes']);
        $this->assertSame(2, $days['2026-01-15']['sessions']);
        $this->assertSame($secondJan15, $days['2026-01-15']['records'][1]['id']);
        $this->assertSame(0, $days['2026-01-15']['records'][0]['rendered_minutes']);
        $this->assertSame(120, $days['2026-01-15']['records'][1]['rendered_minutes']);

        $february = $this->getJson('/api/calendar?month=2026-02')->assertOk();
        $february->assertJsonPath('data.month', '2026-02');
        $febDays = $february->json('data.days');
        $this->assertSame(['2026-02-02'], array_keys($febDays));
        $this->assertSame(0, $febDays['2026-02-02']['rendered_minutes']);
        $this->assertSame(1, $febDays['2026-02-02']['sessions']);
        $this->assertSame($openId, $febDays['2026-02-02']['records'][0]['id']);
        $this->assertSame('open', $febDays['2026-02-02']['records'][0]['status']);
        $this->assertNull($febDays['2026-02-02']['records'][0]['time_out_at']);
        $this->assertNull($febDays['2026-02-02']['records'][0]['rendered_minutes']);

        // Empty month is encoded as a JSON object, not an array.
        $empty = $this->getJson('/api/calendar?month=2025-12')->assertOk();
        $empty->assertJsonPath('data.month', '2025-12');
        $this->assertStringContainsString('"days":{}', $empty->getContent());

        // Omitted month defaults to the current UTC month.
        $this->setNow('2026-01-20 05:00:00');
        $this->getJson('/api/calendar')->assertOk()->assertJsonPath('data.month', '2026-01');
    }

    public function test_calendar_validates_month_and_is_scoped_to_the_user(): void
    {
        $this->actingAsStudent();
        $this->completeSession('2026-01-05 01:00:00', '2026-01-05 03:30:00');

        foreach (['2026-13', '2026-00', '2026-1', 'abc', '2026-01-01'] as $invalid) {
            $this->getJson('/api/calendar?month='.$invalid)
                ->assertUnprocessable()
                ->assertJsonValidationErrors('month');
        }

        $this->actingAs($this->makeUser(), 'web');
        $response = $this->getJson('/api/calendar?month=2026-01')->assertOk();
        $response->assertJsonPath('data.month', '2026-01');
        $this->assertStringContainsString('"days":{}', $response->getContent());
    }

    public function test_report_summary_includes_only_completed_sessions_in_range_with_totals(): void
    {
        $this->seedReportDataset();

        $response = $this->getJson('/api/reports/summary?from=2026-01-05&to=2026-01-10')->assertOk();
        $report = $response->json('data');

        $this->assertSame('2026-01-05', $report['from']);
        $this->assertSame('2026-01-10', $report['to']);
        $this->assertSame('Asia/Manila', $report['timezone']);
        $this->assertNotEmpty($report['generated_at']);
        $this->assertInstanceOf(CarbonImmutable::class, CarbonImmutable::parse($report['generated_at']));

        $this->assertSame([
            'sessions' => 2,
            'gross_minutes' => 385,
            'break_minutes' => 120,
            'rendered_minutes' => 265,
            'regular_minutes' => 265,
            'overtime_minutes' => 0,
            'late_sessions' => 1,
            'self_corrected_sessions' => 1,
            'activities_logged' => 2,
        ], $report['totals']);

        $this->assertCount(2, $report['rows']);

        $this->assertSame([
            'id' => $report['rows'][0]['id'],
            'date' => '2026-01-05',
            'time_in' => '2026-01-05 09:00',
            'time_out' => '2026-01-05 12:00',
            'gross_minutes' => 180,
            'break_minutes' => 60,
            'rendered_minutes' => 120,
            'regular_minutes' => 120,
            'overtime_minutes' => 0,
            'is_late' => false,
            'is_self_corrected' => true,
            'verification_status' => 'unverified',
            'verified_at' => null,
            'verification_reference' => null,
            'policy_version' => 1,
        ], $report['rows'][0]);

        $this->assertSame([
            'id' => $report['rows'][1]['id'],
            'date' => '2026-01-10',
            'time_in' => '2026-01-10 09:05',
            'time_out' => '2026-01-10 12:30',
            'gross_minutes' => 205,
            'break_minutes' => 60,
            'rendered_minutes' => 145,
            'regular_minutes' => 145,
            'overtime_minutes' => 0,
            'is_late' => true,
            'is_self_corrected' => false,
            'verification_status' => 'unverified',
            'verified_at' => null,
            'verification_reference' => null,
            'policy_version' => 2,
        ], $report['rows'][1]);

        // Single-day inclusive range.
        $single = $this->getJson('/api/reports/summary?from=2026-01-10&to=2026-01-10')->assertOk()->json('data');
        $this->assertSame(1, $single['totals']['sessions']);
        $this->assertSame(145, $single['totals']['rendered_minutes']);
        $this->assertCount(1, $single['rows']);
        $this->assertSame('2026-01-10', $single['rows'][0]['date']);

        // Empty range.
        $empty = $this->getJson('/api/reports/summary?from=2026-01-11&to=2026-01-11')->assertOk()->json('data');
        $this->assertSame(0, $empty['totals']['sessions']);
        $this->assertSame(0, $empty['totals']['rendered_minutes']);
        $this->assertSame(0, $empty['totals']['activities_logged']);
        $this->assertSame([], $empty['rows']);

        // The still-open Jan 12 session and the Jan 3 session outside the range never appear.
        $all = $this->getJson('/api/reports/summary?from=2026-01-01&to=2026-01-31')->assertOk()->json('data');
        $this->assertSame(['2026-01-03', '2026-01-05', '2026-01-10'], array_column($all['rows'], 'date'));
        $this->assertSame(3, $all['totals']['sessions']);
        $this->assertSame(60 + 120 + 145, $all['totals']['rendered_minutes']);
        $this->assertSame(3, $all['totals']['activities_logged']);

        // Report times follow the active policy's timezone (Asia/Tokyo = UTC+9 after v3).
        $this->putJson('/api/settings', $this->payloadFromActive(['timezone' => 'Asia/Tokyo']))
            ->assertOk()->assertJsonPath('data.active.version', 3);

        $tokyo = $this->getJson('/api/reports/summary?from=2026-01-05&to=2026-01-10')->assertOk()->json('data');
        $this->assertSame('Asia/Tokyo', $tokyo['timezone']);
        $this->assertSame('2026-01-05 10:00', $tokyo['rows'][0]['time_in']);
        $this->assertSame('2026-01-05 13:00', $tokyo['rows'][0]['time_out']);
        $this->assertSame('2026-01-10 10:05', $tokyo['rows'][1]['time_in']);
        $this->assertSame('2026-01-10 13:30', $tokyo['rows'][1]['time_out']);
        // Totals are minute arithmetic, unaffected by the display timezone.
        $this->assertSame(265, $tokyo['totals']['rendered_minutes']);

        // Another user cannot see these records in their report.
        $this->actingAs($this->makeUser(), 'web');
        $other = $this->getJson('/api/reports/summary?from=2026-01-01&to=2026-01-31')->assertOk()->json('data');
        $this->assertSame(0, $other['totals']['sessions']);
        $this->assertSame([], $other['rows']);
    }

    public function test_report_summary_and_export_validate_query_parameters(): void
    {
        $this->actingAsStudent();

        $this->getJson('/api/reports/summary')
            ->assertUnprocessable()->assertJsonValidationErrors(['from', 'to']);

        $this->getJson('/api/reports/summary?from=2026-01-10&to=2026-01-05')
            ->assertUnprocessable()->assertJsonValidationErrors('to');

        $this->getJson('/api/reports/summary?from=01-05-2026&to=2026-01-10')
            ->assertUnprocessable()->assertJsonValidationErrors('from');

        $this->getJson('/api/reports/export?from=2026-01-01&to=2026-01-31')
            ->assertUnprocessable()->assertJsonValidationErrors('format');

        $this->getJson('/api/reports/export?format=xlsx&from=2026-01-01&to=2026-01-31')
            ->assertUnprocessable()->assertJsonValidationErrors('format');

        $this->getJson('/api/reports/export?format=csv')
            ->assertUnprocessable()->assertJsonValidationErrors(['from', 'to']);

        $this->getJson('/api/reports/export?format=pdf&from=2026-01-10&to=2026-01-05')
            ->assertUnprocessable()->assertJsonValidationErrors('to');

        $this->assertDatabaseCount('audit_logs', 0);
    }

    public function test_csv_export_has_bom_header_rows_totals_and_is_audited(): void
    {
        $this->seedReportDataset();

        $response = $this->getJson('/api/reports/export?format=csv&from=2026-01-05&to=2026-01-10')->assertOk();

        $this->assertStringContainsString('text/csv', (string) $response->headers->get('content-type'));
        $disposition = (string) $response->headers->get('content-disposition');
        $this->assertStringContainsString('attachment', $disposition);
        $this->assertStringContainsString('ojt-attendance-report-2026-01-05-to-2026-01-10.csv', $disposition);

        $content = $response->streamedContent();
        $this->assertStringStartsWith("\xEF\xBB\xBF", $content);

        $lines = explode("\n", trim(substr($content, 3)));
        $this->assertCount(5, $lines);

        $rows = array_map(fn (string $line) => $line === '' ? [] : str_getcsv($line, ',', '"', ''), $lines);

        $this->assertSame([
            'Date', 'Time In', 'Time Out', 'Gross (min)', 'Break (min)', 'Rendered (min)',
            'Regular (min)', 'Overtime (min)', 'Late', 'Self-corrected', 'Verification',
        ], $rows[0]);

        $this->assertSame([
            '2026-01-05', '2026-01-05 09:00', '2026-01-05 12:00', '180', '60', '120', '120', '0', 'No', 'Yes', 'unverified',
        ], $rows[1]);

        $this->assertSame([
            '2026-01-10', '2026-01-10 09:05', '2026-01-10 12:30', '205', '60', '145', '145', '0', 'Yes', 'No', 'unverified',
        ], $rows[2]);

        $this->assertSame([], $rows[3]);

        $this->assertSame([
            'Totals', '', '', '385', '120', '265', '265', '0', '1 late', '1 self-corrected', '',
        ], $rows[4]);

        $audit = AuditLog::where('action', 'reports.exported')->sole();
        $this->assertSame('csv', $audit->after['format']);
        $this->assertSame('2026-01-05', $audit->after['from']);
        $this->assertSame('2026-01-10', $audit->after['to']);
        $this->assertSame(2, $audit->after['sessions']);
        $this->assertNull($audit->auditable_type);
        $this->assertNull($audit->auditable_id);
    }

    public function test_csv_export_for_empty_period_contains_header_bom_and_zero_totals(): void
    {
        $this->actingAsStudent();

        $response = $this->getJson('/api/reports/export?format=csv&from=2026-01-01&to=2026-01-31')->assertOk();

        $content = $response->streamedContent();
        $this->assertStringStartsWith("\xEF\xBB\xBF", $content);

        $lines = explode("\n", trim(substr($content, 3)));
        $this->assertCount(3, $lines);
        $this->assertSame(
            'Date,"Time In","Time Out","Gross (min)","Break (min)","Rendered (min)","Regular (min)","Overtime (min)",Late,Self-corrected,Verification',
            $lines[0],
        );
        $this->assertSame('', $lines[1]);
        $this->assertSame('Totals,,,0,0,0,0,0,"0 late","0 self-corrected",', $lines[2]);

        $audit = AuditLog::where('action', 'reports.exported')->sole();
        $this->assertSame(0, $audit->after['sessions']);
    }

    public function test_pdf_export_returns_a_pdf_document_and_is_audited(): void
    {
        $this->seedReportDataset();

        $response = $this->getJson('/api/reports/export?format=pdf&from=2026-01-05&to=2026-01-10')->assertOk();

        $this->assertStringContainsString('application/pdf', (string) $response->headers->get('content-type'));
        $disposition = (string) $response->headers->get('content-disposition');
        $this->assertStringContainsString('attachment', $disposition);
        $this->assertStringContainsString('ojt-attendance-report-2026-01-05-to-2026-01-10.pdf', $disposition);

        $content = $response->getContent();
        $this->assertStringStartsWith('%PDF', $content);
        $this->assertGreaterThan(1000, strlen($content));

        $audit = AuditLog::where('action', 'reports.exported')->sole();
        $this->assertSame('pdf', $audit->after['format']);
        $this->assertSame(2, $audit->after['sessions']);
    }
}

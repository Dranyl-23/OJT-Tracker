<?php

namespace Tests\Feature;

use App\Models\ActivityLog;
use App\Models\AttendanceBreak;
use App\Models\AttendanceRecord;
use App\Models\AuditLog;
use App\Models\OjtPolicy;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class AttendanceTest extends TestCase
{
    use RefreshDatabase;

    public function test_complete_duty_session_flow_calculates_authoritative_minutes(): void
    {
        $user = $this->actingAsStudent();

        // 09:00 Asia/Manila.
        $this->setNow('2026-01-05 01:00:00');

        $in = $this->postJson('/api/attendance/time-in')->assertCreated();

        $in->assertJsonPath('data.status', 'open')
            ->assertJsonPath('data.attendance_date', '2026-01-05')
            ->assertJsonPath('data.policy_version', 1)
            ->assertJsonPath('data.is_self_corrected', false)
            ->assertJsonPath('data.verification_status', 'unverified')
            ->assertJsonPath('data.breaks', []);

        $recordId = $in->json('data.id');
        $this->assertSame($this->timestamp('2026-01-05 01:00:00'), $this->timestamp($in->json('data.time_in_at')));
        $this->assertNull($in->json('data.time_out_at'));

        $this->getJson('/api/attendance/active')
            ->assertOk()
            ->assertJsonPath('data.id', $recordId)
            ->assertJsonPath('data.status', 'open');

        // 17:30 Asia/Manila → 8h30m gross.
        $this->setNow('2026-01-05 09:30:00');

        $out = $this->postJson('/api/attendance/time-out')->assertOk();

        $out->assertJsonPath('data.id', $recordId)
            ->assertJsonPath('data.status', 'completed')
            ->assertJsonPath('data.attendance_date', '2026-01-05')
            ->assertJsonPath('data.gross_minutes', 510)
            ->assertJsonPath('data.break_minutes', 60)
            ->assertJsonPath('data.net_minutes', 450)
            ->assertJsonPath('data.rendered_minutes', 450)
            ->assertJsonPath('data.regular_minutes', 450)
            ->assertJsonPath('data.overtime_minutes', 0)
            ->assertJsonPath('data.is_late', false)
            ->assertJsonPath('data.is_self_corrected', false)
            ->assertJsonPath('data.verification_status', 'unverified')
            ->assertJsonPath('data.policy_version', 1)
            ->assertJsonPath('data.has_open_break', false);

        $this->assertSame($this->timestamp('2026-01-05 09:30:00'), $this->timestamp($out->json('data.time_out_at')));

        $this->getJson('/api/attendance/active')->assertOk()->assertJsonPath('data', null);

        $record = AttendanceRecord::findOrFail($recordId);
        $this->assertSame($user->id, $record->user_id);
        $this->assertSame('completed', $record->status);
        $this->assertSame(510, $record->gross_minutes);
        $this->assertSame(60, $record->break_minutes);
        $this->assertSame(450, $record->net_minutes);
        $this->assertSame(450, $record->rendered_minutes);
        $this->assertSame(450, $record->regular_minutes);
        $this->assertSame(0, $record->overtime_minutes);
        $this->assertSame('unverified', $record->verification_status);

        $timeInAudit = AuditLog::where('action', 'attendance.time_in')->sole();
        $this->assertNull($timeInAudit->before);
        $this->assertSame('open', $timeInAudit->after['status']);
        $this->assertSame($recordId, $timeInAudit->auditable_id);
        $this->assertSame(AttendanceRecord::class, $timeInAudit->auditable_type);

        $timeOutAudit = AuditLog::where('action', 'attendance.time_out')->sole();
        $this->assertSame('open', $timeOutAudit->before['status']);
        $this->assertSame('completed', $timeOutAudit->after['status']);
        $this->assertSame(450, $timeOutAudit->after['rendered_minutes']);
        $this->assertSame('unverified', $timeOutAudit->after['verification_status']);
    }

    public function test_time_in_twice_is_rejected_with_conflict(): void
    {
        $user = $this->actingAsStudent();
        $this->setNow('2026-01-05 01:00:00');

        $this->postJson('/api/attendance/time-in')->assertCreated();

        $response = $this->postJson('/api/attendance/time-in')
            ->assertStatus(409)
            ->assertJsonPath('code', 'already_timed_in');

        $this->assertNotEmpty($response->json('message'));
        $this->assertSame(1, AttendanceRecord::where('user_id', $user->id)->count());
    }

    public function test_another_users_open_session_does_not_block_a_new_user(): void
    {
        $userA = $this->actingAsStudent();
        $userB = $this->makeUser();

        $this->setNow('2026-01-05 01:00:00');
        $sessionA = $this->postJson('/api/attendance/time-in')->assertCreated()->json('data.id');

        $this->actingAs($userB, 'web');
        $this->setNow('2026-01-05 01:05:00');
        $sessionB = $this->postJson('/api/attendance/time-in')->assertCreated()->json('data.id');

        $this->assertNotSame($sessionA, $sessionB);

        $this->getJson('/api/attendance/active')->assertOk()->assertJsonPath('data.id', $sessionB);

        $this->actingAs($userA, 'web');
        $this->getJson('/api/attendance/active')->assertOk()->assertJsonPath('data.id', $sessionA);
    }

    public function test_time_out_without_an_open_session_is_rejected(): void
    {
        $this->actingAsStudent();

        $this->postJson('/api/attendance/time-out')
            ->assertStatus(409)
            ->assertJsonPath('code', 'no_open_session');
    }

    public function test_time_out_uses_the_policy_version_captured_at_time_in(): void
    {
        $user = $this->actingAsStudent();

        $this->setNow('2026-01-05 01:00:00');
        $first = $this->postJson('/api/attendance/time-in')->assertCreated();
        $first->assertJsonPath('data.policy_version', 1);

        // Change the fixed break to 30 minutes while the session is still open → new version v2.
        $this->putJson('/api/settings', $this->payloadFromActive(['fixed_break_minutes' => 30]))
            ->assertOk()
            ->assertJsonPath('meta.created', true)
            ->assertJsonPath('data.active.version', 2);

        $v1 = OjtPolicy::where('user_id', $user->id)->where('version', 1)->sole();
        $v2 = OjtPolicy::where('user_id', $user->id)->where('version', 2)->sole();

        // Finish the first session: it must still use v1 (60 minute break).
        $this->setNow('2026-01-05 09:30:00');
        $firstOut = $this->postJson('/api/attendance/time-out')->assertOk();
        $firstOut->assertJsonPath('data.policy_version', 1)
            ->assertJsonPath('data.break_minutes', 60)
            ->assertJsonPath('data.rendered_minutes', 450);

        $firstRecord = AttendanceRecord::findOrFail($first->json('data.id'));
        $this->assertSame($v1->id, $firstRecord->ojt_policy_id);
        $this->assertSame(60, $firstRecord->break_minutes);

        // A new session the next day uses the new version v2 (30 minute break).
        $this->setNow('2026-01-06 01:00:00');
        $second = $this->postJson('/api/attendance/time-in')->assertCreated();
        $second->assertJsonPath('data.policy_version', 2);

        $this->setNow('2026-01-06 09:30:00');
        $this->postJson('/api/attendance/time-out')
            ->assertOk()
            ->assertJsonPath('data.policy_version', 2)
            ->assertJsonPath('data.break_minutes', 30)
            ->assertJsonPath('data.rendered_minutes', 480);

        $this->assertSame($v2->id, AttendanceRecord::findOrFail($second->json('data.id'))->ojt_policy_id);

        // The first record is untouched by later policy versions.
        $freshFirst = $firstRecord->fresh();
        $this->assertSame($v1->id, $freshFirst->ojt_policy_id);
        $this->assertSame(450, $freshFirst->rendered_minutes);
        $this->assertSame(486 * 60, $v1->required_minutes);
    }

    public function test_manual_breaks_are_started_ended_and_deducted(): void
    {
        $user = $this->actingAsStudent();

        $this->putJson('/api/settings', $this->payloadFromActive(['break_policy' => 'manual']))
            ->assertOk()
            ->assertJsonPath('data.active.version', 2);

        $this->setNow('2026-01-05 01:00:00');
        $sessionId = $this->postJson('/api/attendance/time-in')->assertCreated()->json('data.id');

        // Break 1: 11:00–11:40 Manila (40 minutes).
        $this->setNow('2026-01-05 03:00:00');
        $start = $this->postJson("/api/attendance/{$sessionId}/breaks")->assertCreated();
        $start->assertJsonPath('data.has_open_break', true)
            ->assertJsonCount(1, 'data.breaks')
            ->assertJsonPath('data.breaks.0.is_open', true)
            ->assertJsonPath('data.breaks.0.minutes', null);

        $breakId = $start->json('data.breaks.0.id');

        $this->postJson("/api/attendance/{$sessionId}/breaks")
            ->assertStatus(409)
            ->assertJsonPath('code', 'break_already_open');

        // Timing out while a break is open is rejected.
        $this->setNow('2026-01-05 03:20:00');
        $this->postJson('/api/attendance/time-out')
            ->assertStatus(409)
            ->assertJsonPath('code', 'open_break');

        $this->setNow('2026-01-05 03:40:00');
        $ended = $this->patchJson("/api/attendance/breaks/{$breakId}/end")->assertOk();
        $ended->assertJsonPath('data.has_open_break', false)
            ->assertJsonPath('data.breaks.0.is_open', false)
            ->assertJsonPath('data.breaks.0.minutes', 40);
        $this->assertSame($this->timestamp('2026-01-05 03:40:00'), $this->timestamp($ended->json('data.breaks.0.break_end_at')));

        $this->patchJson("/api/attendance/breaks/{$breakId}/end")
            ->assertStatus(409)
            ->assertJsonPath('code', 'break_already_ended');

        // Break 2: 13:00–13:15 Manila (15 minutes).
        $this->setNow('2026-01-05 05:00:00');
        $second = $this->postJson("/api/attendance/{$sessionId}/breaks")->assertCreated();
        $second->assertJsonCount(2, 'data.breaks');
        $secondId = $second->json('data.breaks.1.id');

        $this->setNow('2026-01-05 05:15:00');
        $this->patchJson("/api/attendance/breaks/{$secondId}/end")->assertOk();

        // Time out at 17:00 Manila → 8h gross − 55m breaks = 425m.
        $this->setNow('2026-01-05 09:00:00');
        $this->postJson('/api/attendance/time-out')
            ->assertOk()
            ->assertJsonPath('data.gross_minutes', 480)
            ->assertJsonPath('data.break_minutes', 55)
            ->assertJsonPath('data.net_minutes', 425)
            ->assertJsonPath('data.rendered_minutes', 425)
            ->assertJsonPath('data.regular_minutes', 425)
            ->assertJsonCount(2, 'data.breaks');

        $record = AttendanceRecord::findOrFail($sessionId);
        $this->assertSame($user->id, $record->user_id);
        $this->assertSame(2, $record->breaks()->count());
        $this->assertSame(2, AuditLog::where('action', 'attendance.break_started')->count());
        $this->assertSame(2, AuditLog::where('action', 'attendance.break_ended')->count());
    }

    public function test_manual_breaks_cannot_be_started_when_policy_is_fixed(): void
    {
        $this->actingAsStudent();
        $this->setNow('2026-01-05 01:00:00');
        $sessionId = $this->postJson('/api/attendance/time-in')->assertCreated()->json('data.id');

        $this->postJson("/api/attendance/{$sessionId}/breaks")
            ->assertStatus(409)
            ->assertJsonPath('code', 'breaks_not_enabled');

        $this->assertDatabaseCount('attendance_breaks', 0);
    }

    public function test_manual_breaks_cannot_be_started_on_a_completed_session(): void
    {
        $this->actingAsStudent();

        $this->putJson('/api/settings', $this->payloadFromActive(['break_policy' => 'manual']))->assertOk();

        $this->setNow('2026-01-05 01:00:00');
        $sessionId = $this->postJson('/api/attendance/time-in')->assertCreated()->json('data.id');

        $this->setNow('2026-01-05 03:00:00');
        $this->postJson('/api/attendance/time-out')->assertOk();

        $this->postJson("/api/attendance/{$sessionId}/breaks")
            ->assertStatus(409)
            ->assertJsonPath('code', 'session_not_open');
    }

    public function test_rounding_and_overtime_policy_fields_are_applied_at_time_out(): void
    {
        $user = $this->actingAsStudent();

        $this->putJson('/api/settings', $this->payloadFromActive([
            'rounding_mode' => 'ceiling',
            'rounding_increment_minutes' => 15,
            'overtime_enabled' => true,
            'daily_regular_minutes' => 480,
        ]))->assertOk()->assertJsonPath('data.active.version', 2);

        $this->setNow('2026-01-05 01:00:00');
        $this->postJson('/api/attendance/time-in')->assertCreated()->assertJsonPath('data.policy_version', 2);

        // 09:00 → 18:01 Manila = 541 gross − 60 fixed break = 481 net → ceiling to 495.
        $this->setNow('2026-01-05 10:01:00');
        $this->postJson('/api/attendance/time-out')
            ->assertOk()
            ->assertJsonPath('data.gross_minutes', 541)
            ->assertJsonPath('data.break_minutes', 60)
            ->assertJsonPath('data.net_minutes', 481)
            ->assertJsonPath('data.rendered_minutes', 495)
            ->assertJsonPath('data.regular_minutes', 480)
            ->assertJsonPath('data.overtime_minutes', 15);

        $record = AttendanceRecord::where('user_id', $user->id)->sole();
        $this->assertSame(495, $record->rendered_minutes);
        $this->assertSame(480, $record->regular_minutes);
        $this->assertSame(15, $record->overtime_minutes);
    }

    public function test_late_flag_is_computed_from_shift_start_and_grace_in_policy_timezone(): void
    {
        $this->actingAsStudent();

        $this->putJson('/api/settings', $this->payloadFromActive([
            'shift_start' => '09:00',
            'shift_end' => '17:00',
            'grace_minutes' => 15,
        ]))->assertOk()->assertJsonPath('data.active.version', 2);

        // Day 1: 09:15:00 Manila — exactly on the grace boundary, not late.
        $this->setNow('2026-01-05 01:15:00');
        $first = $this->postJson('/api/attendance/time-in')->assertCreated();
        $first->assertJsonPath('data.is_late', false)
            ->assertJsonPath('data.attendance_date', '2026-01-05')
            ->assertJsonPath('data.policy_version', 2);

        $this->setNow('2026-01-05 09:00:00');
        $this->postJson('/api/attendance/time-out')->assertOk()->assertJsonPath('data.is_late', false);

        // Day 2: 09:15:01 Manila — one second past grace, late.
        $this->setNow('2026-01-06 01:15:01');
        $second = $this->postJson('/api/attendance/time-in')->assertCreated();
        $second->assertJsonPath('data.is_late', true)
            ->assertJsonPath('data.attendance_date', '2026-01-06');

        $this->setNow('2026-01-06 09:00:00');
        $this->postJson('/api/attendance/time-out')->assertOk()->assertJsonPath('data.is_late', true);
    }

    public function test_attendable_date_and_late_flag_use_policy_timezone(): void
    {
        $this->actingAsStudent();

        $this->putJson('/api/settings', $this->payloadFromActive([
            'timezone' => 'America/New_York',
            'shift_start' => '21:00',
            'shift_end' => '23:00',
            'grace_minutes' => 5,
        ]))->assertOk()->assertJsonPath('data.active.timezone', 'America/New_York');

        // 2026-01-06 03:00 UTC == 2026-01-05 22:00 EST → business date is still Jan 5, 1h after shift start.
        $this->setNow('2026-01-06 03:00:00');
        $response = $this->postJson('/api/attendance/time-in')->assertCreated();

        $response->assertJsonPath('data.attendance_date', '2026-01-05')
            ->assertJsonPath('data.is_late', true);
    }

    public function test_time_in_near_midnight_uses_manila_business_date(): void
    {
        $this->actingAsStudent();

        // 2026-01-05 16:30 UTC == 2026-01-06 00:30 Asia/Manila.
        $this->setNow('2026-01-05 16:30:00');
        $this->postJson('/api/attendance/time-in')
            ->assertCreated()
            ->assertJsonPath('data.attendance_date', '2026-01-06');
    }

    public function test_time_out_earlier_than_time_in_is_rejected(): void
    {
        $this->actingAsStudent();

        $this->setNow('2026-01-05 01:00:00');
        $this->postJson('/api/attendance/time-in')->assertCreated();

        $this->setNow('2026-01-05 00:59:59');
        $this->postJson('/api/attendance/time-out')
            ->assertStatus(409)
            ->assertJsonPath('code', 'invalid_clock');

        $this->assertSame('open', AttendanceRecord::sole()->status);

        $this->setNow('2026-01-05 02:00:00');
        $this->postJson('/api/attendance/time-out')
            ->assertOk()
            ->assertJsonPath('data.status', 'completed');
    }

    public function test_remarks_can_be_updated_cleared_and_are_audited(): void
    {
        $this->actingAsStudent();

        $this->setNow('2026-01-05 01:00:00');
        $id = $this->postJson('/api/attendance/time-in')->assertCreated()->json('data.id');

        $this->setNow('2026-01-05 05:00:00');
        $this->patchJson("/api/attendance/{$id}/remarks", ['remarks' => 'Assisted with deployment.'])
            ->assertOk()
            ->assertJsonPath('data.remarks', 'Assisted with deployment.');

        $audit = AuditLog::where('action', 'attendance.remarks_updated')->sole();
        $this->assertSame(['remarks' => null], $audit->before);
        $this->assertSame(['remarks' => 'Assisted with deployment.'], $audit->after);

        $this->patchJson("/api/attendance/{$id}/remarks", ['remarks' => null])
            ->assertOk()
            ->assertJsonPath('data.remarks', null);

        $this->assertSame(2, AuditLog::where('action', 'attendance.remarks_updated')->count());

        $this->patchJson("/api/attendance/{$id}/remarks", ['remarks' => str_repeat('x', 1001)])
            ->assertUnprocessable()
            ->assertJsonValidationErrors('remarks');

        $this->patchJson("/api/attendance/{$id}/remarks", ['remarks' => 12345])
            ->assertUnprocessable()
            ->assertJsonValidationErrors('remarks');

        // Remarks never change calculated minutes.
        $record = AttendanceRecord::findOrFail($id);
        $this->assertNull($record->rendered_minutes);
    }

    public function test_attendance_list_supports_filters_ordering_and_pagination(): void
    {
        $this->actingAsStudent();

        // Jan 5: 09:00–11:30 Manila → 150 gross, 90 rendered.
        $this->setNow('2026-01-05 01:00:00');
        $firstId = $this->postJson('/api/attendance/time-in')->assertCreated()->json('data.id');
        $this->setNow('2026-01-05 03:30:00');
        $this->postJson('/api/attendance/time-out')->assertOk();

        // Jan 10: 09:00–12:30 Manila → 210 gross, 150 rendered.
        $this->setNow('2026-01-10 01:00:00');
        $secondId = $this->postJson('/api/attendance/time-in')->assertCreated()->json('data.id');
        $this->setNow('2026-01-10 04:30:00');
        $this->postJson('/api/attendance/time-out')->assertOk();

        // Jan 12: open session.
        $this->setNow('2026-01-12 01:00:00');
        $thirdId = $this->postJson('/api/attendance/time-in')->assertCreated()->json('data.id');

        $all = $this->getJson('/api/attendance')->assertOk();
        $this->assertSame([$thirdId, $secondId, $firstId], array_column($all->json('data'), 'id'));
        $all->assertJsonPath('meta.total', 3);
        $all->assertJsonCount(3, 'data');

        $completed = $this->getJson('/api/attendance?status=completed')->assertOk();
        $this->assertSame([$secondId, $firstId], array_column($completed->json('data'), 'id'));
        $completed->assertJsonPath('meta.total', 2);

        $open = $this->getJson('/api/attendance?status=open')->assertOk();
        $this->assertSame([$thirdId], array_column($open->json('data'), 'id'));

        $range = $this->getJson('/api/attendance?from=2026-01-06&to=2026-01-11')->assertOk();
        $this->assertSame([$secondId], array_column($range->json('data'), 'id'));

        $page = $this->getJson('/api/attendance?per_page=5&page=1')->assertOk();
        $page->assertJsonPath('meta.per_page', 5)->assertJsonPath('meta.total', 3);

        $this->getJson('/api/attendance?from=2026-01-11&to=2026-01-06')
            ->assertUnprocessable()
            ->assertJsonValidationErrors('to');

        $this->getJson('/api/attendance?status=pending')
            ->assertUnprocessable()
            ->assertJsonValidationErrors('status');

        $this->getJson('/api/attendance?per_page=4')
            ->assertUnprocessable()
            ->assertJsonValidationErrors('per_page');

        $this->getJson('/api/attendance?per_page=51')
            ->assertUnprocessable()
            ->assertJsonValidationErrors('per_page');
    }

    public function test_attendance_detail_includes_corrections_and_record_audit_logs(): void
    {
        $this->actingAsStudent();

        $this->setNow('2026-01-05 01:00:00');
        $id = $this->postJson('/api/attendance/time-in')->assertCreated()->json('data.id');

        $this->setNow('2026-01-05 03:30:00');
        $this->postJson('/api/attendance/time-out')->assertOk();

        $response = $this->getJson("/api/attendance/{$id}")->assertOk();

        $response->assertJsonPath('data.id', $id)
            ->assertJsonPath('data.policy_version', 1)
            ->assertJsonPath('meta.corrections', []);

        $actions = array_column($response->json('meta.audit_logs'), 'action');
        $this->assertSame(['attendance.time_out', 'attendance.time_in'], $actions);
        $this->assertSame('AttendanceRecord', $response->json('meta.audit_logs.0.auditable_type'));

        $this->getJson('/api/attendance/999999')->assertNotFound();
    }

    public function test_users_cannot_view_or_modify_another_users_attendance(): void
    {
        $owner = $this->actingAsStudent();

        $this->setNow('2026-01-05 01:00:00');
        $recordId = $this->postJson('/api/attendance/time-in')->assertCreated()->json('data.id');
        $this->setNow('2026-01-05 03:30:00');
        $this->postJson('/api/attendance/time-out')->assertOk();

        $intruder = $this->makeUser();
        $this->actingAs($intruder, 'web');

        $this->getJson("/api/attendance/{$recordId}")->assertForbidden();

        $this->patchJson("/api/attendance/{$recordId}/remarks", ['remarks' => 'Hacked'])
            ->assertForbidden();

        $this->postJson("/api/attendance/{$recordId}/corrections", [
            'time_in_at' => '2026-01-05T01:00:00Z',
            'time_out_at' => '2026-01-05T05:00:00Z',
            'reason' => 'Trying to change someone else record',
        ])->assertForbidden();

        $this->postJson("/api/attendance/{$recordId}/breaks")->assertForbidden();

        $list = $this->getJson('/api/attendance')->assertOk();
        $this->assertSame([], $list->json('data'));
        $list->assertJsonPath('meta.total', 0);

        $this->assertDatabaseCount('attendance_records', 1);
        $this->assertDatabaseCount('attendance_breaks', 0);
        $this->assertDatabaseCount('attendance_corrections', 0);
        $this->assertDatabaseMissing('attendance_records', ['remarks' => 'Hacked']);
        $this->assertSame($owner->id, AttendanceRecord::findOrFail($recordId)->user_id);
    }

    public function test_another_user_cannot_end_someone_elses_break(): void
    {
        $this->actingAsStudent();
        $this->putJson('/api/settings', $this->payloadFromActive(['break_policy' => 'manual']))->assertOk();

        $this->setNow('2026-01-05 01:00:00');
        $recordId = $this->postJson('/api/attendance/time-in')->assertCreated()->json('data.id');
        $this->setNow('2026-01-05 03:00:00');
        $breakId = $this->postJson("/api/attendance/{$recordId}/breaks")->assertCreated()->json('data.breaks.0.id');

        $this->actingAs($this->makeUser(), 'web');

        $this->patchJson("/api/attendance/breaks/{$breakId}/end")->assertForbidden();

        $break = AttendanceBreak::findOrFail($breakId);
        $this->assertNull($break->break_end_at);
        $this->assertNotSame($break->attendanceRecord->user_id, auth()->id());
    }

    public function test_changing_break_to_non_deductible_keeps_gross_minutes(): void
    {
        $this->actingAsStudent();

        $this->putJson('/api/settings', $this->payloadFromActive(['breaks_deductible' => false]))->assertOk();

        $this->setNow('2026-01-05 01:00:00');
        $this->postJson('/api/attendance/time-in')->assertCreated();

        $this->setNow('2026-01-05 03:30:00');
        $this->postJson('/api/attendance/time-out')
            ->assertOk()
            ->assertJsonPath('data.gross_minutes', 150)
            ->assertJsonPath('data.break_minutes', 0)
            ->assertJsonPath('data.rendered_minutes', 150)
            ->assertJsonPath('data.regular_minutes', 150);
    }

    public function test_short_session_renders_zero_minutes_when_fixed_break_covers_it(): void
    {
        $this->actingAsStudent();

        $this->setNow('2026-01-05 01:00:00');
        $this->postJson('/api/attendance/time-in')->assertCreated();

        $this->setNow('2026-01-05 01:30:00');
        $this->postJson('/api/attendance/time-out')
            ->assertOk()
            ->assertJsonPath('data.gross_minutes', 30)
            ->assertJsonPath('data.break_minutes', 30)
            ->assertJsonPath('data.net_minutes', 0)
            ->assertJsonPath('data.rendered_minutes', 0)
            ->assertJsonPath('data.regular_minutes', 0)
            ->assertJsonPath('activity', null);
    }

    public function test_time_out_can_atomically_log_linked_activity_and_remarks_without_altering_minutes(): void
    {
        $user = $this->actingAsStudent();

        // 09:00 Asia/Manila -> 17:30 Asia/Manila (510 gross - 60 fixed break = 450 rendered).
        $this->setNow('2026-01-05 01:00:00');
        $recordId = $this->postJson('/api/attendance/time-in')->assertCreated()->json('data.id');

        // Description without title is rejected with 422 and keeps session open.
        $this->setNow('2026-01-05 09:30:00');
        $this->postJson('/api/attendance/time-out', [
            'activity_description' => 'Notes without a title',
        ])->assertUnprocessable()->assertJsonValidationErrors('activity_title');

        $this->assertSame('open', AttendanceRecord::findOrFail($recordId)->status);
        $this->assertDatabaseCount('activity_logs', 0);

        // Valid quick activity + shift remarks saves atomically and leaves rendered minutes unchanged.
        $out = $this->postJson('/api/attendance/time-out', [
            'activity_title' => 'Built REST API feature tests',
            'activity_description' => 'Added review moderation and Time Out quick activity test cases.',
            'remarks' => 'WFH setup approved by supervisor.',
        ])->assertOk();

        $out->assertJsonPath('data.id', $recordId)
            ->assertJsonPath('data.status', 'completed')
            ->assertJsonPath('data.rendered_minutes', 450)
            ->assertJsonPath('data.remarks', 'WFH setup approved by supervisor.')
            ->assertJsonPath('activity.title', 'Built REST API feature tests')
            ->assertJsonPath('activity.description', 'Added review moderation and Time Out quick activity test cases.')
            ->assertJsonPath('activity.attendance_record_id', $recordId)
            ->assertJsonPath('activity.log_date', '2026-01-05')
            ->assertJsonPath('activity.duration_minutes', null);

        $activity = ActivityLog::where('user_id', $user->id)->sole();
        $this->assertSame($recordId, $activity->attendance_record_id);
        $this->assertNull($activity->duration_minutes);
        $this->assertDatabaseHas('audit_logs', ['action' => 'activity.created', 'user_id' => $user->id]);
    }
}

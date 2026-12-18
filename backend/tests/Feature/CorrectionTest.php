<?php

namespace Tests\Feature;

use App\Models\AttendanceBreak;
use App\Models\AttendanceCorrection;
use App\Models\AttendanceRecord;
use App\Models\AuditLog;
use App\Models\OjtPolicy;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class CorrectionTest extends TestCase
{
    use RefreshDatabase;

    private function createCompletedSession(string $inUtc, string $outUtc): int
    {
        $this->setNow($inUtc);
        $id = $this->postJson('/api/attendance/time-in')->assertCreated()->json('data.id');

        $this->setNow($outUtc);
        $this->postJson('/api/attendance/time-out')->assertOk();

        return $id;
    }

    /**
     * @param  array<string, mixed>  $overrides
     * @return array<string, mixed>
     */
    private function correctionPayload(array $overrides = []): array
    {
        return array_merge([
            'time_in_at' => '2026-01-05T02:00:00Z',
            'time_out_at' => '2026-01-05T10:00:00Z',
            'reason' => 'Forgot to time out before leaving the office.',
        ], $overrides);
    }

    public function test_requesting_and_applying_a_correction_recalculates_and_audits(): void
    {
        $user = $this->actingAsStudent();
        $recordId = $this->createCompletedSession('2026-01-05 01:00:00', '2026-01-05 03:30:00');

        $original = AttendanceRecord::findOrFail($recordId);
        $this->assertSame(90, $original->rendered_minutes);

        $request = $this->postJson("/api/attendance/{$recordId}/corrections", $this->correctionPayload())
            ->assertCreated();

        $request->assertJsonPath('data.status', 'pending')
            ->assertJsonPath('data.attendance_record_id', $recordId)
            ->assertJsonPath('data.reason', 'Forgot to time out before leaving the office.')
            ->assertJsonPath('data.original_snapshot.rendered_minutes', 90)
            ->assertJsonPath('data.original_snapshot.policy_version', 1);

        $correctionId = $request->json('data.id');
        $this->assertSame($this->timestamp('2026-01-05 02:00:00'), $this->timestamp($request->json('data.proposed_time_in_at')));
        $this->assertSame($this->timestamp('2026-01-05 10:00:00'), $this->timestamp($request->json('data.proposed_time_out_at')));

        // Pending request does not touch the record yet.
        $this->assertSame(90, AttendanceRecord::findOrFail($recordId)->rendered_minutes);

        $requestedAudit = AuditLog::where('action', 'correction.requested')->sole();
        $this->assertSame($correctionId, $requestedAudit->after['correction_id']);
        $this->assertSame($recordId, $requestedAudit->auditable_id);

        $applied = $this->postJson("/api/corrections/{$correctionId}/apply", ['review_notes' => 'Approved by self.'])
            ->assertOk();

        // Corrected 02:00–10:00 UTC = 480 gross − 60 fixed break = 420 rendered.
        $applied->assertJsonPath('data.id', $recordId)
            ->assertJsonPath('data.status', 'completed')
            ->assertJsonPath('data.attendance_date', '2026-01-05')
            ->assertJsonPath('data.gross_minutes', 480)
            ->assertJsonPath('data.break_minutes', 60)
            ->assertJsonPath('data.net_minutes', 420)
            ->assertJsonPath('data.rendered_minutes', 420)
            ->assertJsonPath('data.regular_minutes', 420)
            ->assertJsonPath('data.overtime_minutes', 0)
            ->assertJsonPath('data.is_self_corrected', true)
            ->assertJsonPath('data.is_late', false)
            ->assertJsonPath('data.verification_status', 'unverified')
            ->assertJsonPath('data.policy_version', 1);

        $this->assertSame($this->timestamp('2026-01-05 02:00:00'), $this->timestamp($applied->json('data.time_in_at')));
        $this->assertSame($this->timestamp('2026-01-05 10:00:00'), $this->timestamp($applied->json('data.time_out_at')));

        $record = AttendanceRecord::findOrFail($recordId);
        $this->assertSame(420, $record->rendered_minutes);
        $this->assertSame(OjtPolicy::where('user_id', $user->id)->where('version', 1)->value('id'), $record->ojt_policy_id);
        $this->assertTrue($record->is_self_corrected);
        $this->assertSame('unverified', $record->verification_status);

        $correction = AttendanceCorrection::findOrFail($correctionId);
        $this->assertSame('applied', $correction->status);
        $this->assertSame($user->id, $correction->requested_by);
        $this->assertSame($user->id, $correction->reviewed_by);
        $this->assertNotNull($correction->reviewed_at);
        $this->assertNotNull($correction->applied_at);
        $this->assertSame('Approved by self.', $correction->review_notes);
        $this->assertSame(90, $correction->original_snapshot['rendered_minutes']);

        $appliedAudit = AuditLog::where('action', 'correction.applied')->sole();
        $this->assertSame(90, $appliedAudit->before['rendered_minutes']);
        $this->assertFalse($appliedAudit->before['is_self_corrected']);
        $this->assertSame(420, $appliedAudit->after['rendered_minutes']);
        $this->assertTrue($appliedAudit->after['is_self_corrected']);
        $this->assertSame($correctionId, $appliedAudit->after['correction_id']);
        $this->assertSame('self_approved_without_supervisor', $appliedAudit->after['approval_type']);
        $this->assertSame(90, $appliedAudit->after['original_snapshot']['rendered_minutes']);

        $list = $this->getJson('/api/corrections')->assertOk();
        $list->assertJsonPath('data.0.id', $correctionId)
            ->assertJsonPath('data.0.status', 'applied')
            ->assertJsonPath('data.0.reviewer_name', $user->name)
            ->assertJsonPath('data.0.review_notes', 'Approved by self.');

        $detail = $this->getJson("/api/attendance/{$recordId}")->assertOk();
        $detail->assertJsonPath('meta.corrections.0.id', $correctionId)
            ->assertJsonPath('meta.corrections.0.status', 'applied');

        $actions = array_column($detail->json('meta.audit_logs'), 'action');
        $this->assertContains('correction.requested', $actions);
        $this->assertContains('correction.applied', $actions);
    }

    public function test_correction_request_validation(): void
    {
        $this->actingAsStudent();
        $recordId = $this->createCompletedSession('2026-01-05 01:00:00', '2026-01-05 03:30:00');

        $cases = [
            'missing fields' => [null, ['time_in_at', 'time_out_at', 'reason']],
            'time out before time in' => [['time_in_at' => '2026-01-05T10:00:00Z', 'time_out_at' => '2026-01-05T02:00:00Z'], ['time_out_at']],
            'time out equal to time in' => [['time_in_at' => '2026-01-05T10:00:00Z', 'time_out_at' => '2026-01-05T10:00:00Z'], ['time_out_at']],
            'invalid date' => [['time_in_at' => 'not-a-date'], ['time_in_at']],
            'reason too short' => [['reason' => 'oops'], ['reason']],
            'reason too long' => [['reason' => str_repeat('a', 2001)], ['reason']],
            'reason not a string' => [['reason' => ['array']], ['reason']],
        ];

        foreach ($cases as $label => [$overrides, $expectedErrors]) {
            $payload = $overrides === null ? [] : $this->correctionPayload($overrides);

            $this->postJson("/api/attendance/{$recordId}/corrections", $payload)
                ->assertUnprocessable()
                ->assertJsonValidationErrors($expectedErrors);
        }

        $this->assertDatabaseCount('attendance_corrections', 0);
        $this->assertSame(90, AttendanceRecord::findOrFail($recordId)->rendered_minutes);
    }

    public function test_correction_cannot_be_requested_for_an_open_session(): void
    {
        $this->actingAsStudent();
        $this->setNow('2026-01-05 01:00:00');
        $recordId = $this->postJson('/api/attendance/time-in')->assertCreated()->json('data.id');

        $this->postJson("/api/attendance/{$recordId}/corrections", $this->correctionPayload())
            ->assertStatus(409)
            ->assertJsonPath('code', 'correction_requires_completed');

        $this->assertDatabaseCount('attendance_corrections', 0);
    }

    public function test_correction_on_unknown_or_foreign_record_is_rejected(): void
    {
        $this->actingAsStudent();
        $recordId = $this->createCompletedSession('2026-01-05 01:00:00', '2026-01-05 03:30:00');

        $this->postJson('/api/attendance/999999/corrections', $this->correctionPayload())->assertNotFound();

        $this->actingAs($this->makeUser(), 'web');
        $this->postJson("/api/attendance/{$recordId}/corrections", $this->correctionPayload())->assertForbidden();

        $this->assertDatabaseCount('attendance_corrections', 0);
    }

    public function test_reviewed_corrections_cannot_be_reviewed_again(): void
    {
        $this->actingAsStudent();
        $recordId = $this->createCompletedSession('2026-01-05 01:00:00', '2026-01-05 03:30:00');

        $firstId = $this->postJson("/api/attendance/{$recordId}/corrections", $this->correctionPayload())
            ->assertCreated()->json('data.id');

        $this->postJson("/api/corrections/{$firstId}/apply")->assertOk();

        $this->postJson("/api/corrections/{$firstId}/apply")
            ->assertStatus(409)
            ->assertJsonPath('code', 'correction_already_reviewed');

        $this->postJson("/api/corrections/{$firstId}/reject")
            ->assertStatus(409)
            ->assertJsonPath('code', 'correction_already_reviewed');

        $this->assertSame('applied', AttendanceCorrection::findOrFail($firstId)->status);
    }

    public function test_rejecting_a_correction_keeps_record_unchanged_and_audits(): void
    {
        $user = $this->actingAsStudent();
        $recordId = $this->createCompletedSession('2026-01-05 01:00:00', '2026-01-05 03:30:00');

        $correctionId = $this->postJson("/api/attendance/{$recordId}/corrections", $this->correctionPayload())
            ->assertCreated()->json('data.id');

        $rejected = $this->postJson("/api/corrections/{$correctionId}/reject", ['review_notes' => 'Wrong date.'])
            ->assertOk();

        $rejected->assertJsonPath('data.id', $correctionId)
            ->assertJsonPath('data.status', 'rejected')
            ->assertJsonPath('data.reviewed_by', $user->id)
            ->assertJsonPath('data.review_notes', 'Wrong date.');

        $this->assertNotNull($rejected->json('data.reviewed_at'));
        $this->assertNull($rejected->json('data.applied_at'));

        $record = AttendanceRecord::findOrFail($recordId);
        $this->assertSame(90, $record->rendered_minutes);
        $this->assertFalse($record->is_self_corrected);
        $this->assertSame('unverified', $record->verification_status);

        $audit = AuditLog::where('action', 'correction.rejected')->sole();
        $this->assertSame('pending', $audit->before['status']);
        $this->assertSame('rejected', $audit->after['status']);
        $this->assertSame('Wrong date.', $audit->after['review_notes']);

        $this->postJson("/api/corrections/{$correctionId}/apply")
            ->assertStatus(409)
            ->assertJsonPath('code', 'correction_already_reviewed');

        $this->assertSame(90, AttendanceRecord::findOrFail($recordId)->rendered_minutes);
    }

    public function test_review_notes_length_is_validated_on_apply_and_reject(): void
    {
        $this->actingAsStudent();
        $recordId = $this->createCompletedSession('2026-01-05 01:00:00', '2026-01-05 03:30:00');

        $correctionId = $this->postJson("/api/attendance/{$recordId}/corrections", $this->correctionPayload())
            ->assertCreated()->json('data.id');

        $longNotes = ['review_notes' => str_repeat('n', 1001)];

        $this->postJson("/api/corrections/{$correctionId}/apply", $longNotes)
            ->assertUnprocessable()->assertJsonValidationErrors('review_notes');

        $this->postJson("/api/corrections/{$correctionId}/reject", $longNotes)
            ->assertUnprocessable()->assertJsonValidationErrors('review_notes');

        $this->assertSame('pending', AttendanceCorrection::findOrFail($correctionId)->status);
    }

    public function test_correction_recomputes_late_flag_rounding_overtime_and_business_date(): void
    {
        $this->actingAsStudent();

        $this->putJson('/api/settings', $this->payloadFromActive([
            'shift_start' => '09:00',
            'shift_end' => '17:00',
            'grace_minutes' => 0,
            'rounding_mode' => 'ceiling',
            'rounding_increment_minutes' => 15,
            'overtime_enabled' => true,
            'daily_regular_minutes' => 480,
        ]))->assertOk()->assertJsonPath('data.active.version', 2);

        // Original session: 09:00–11:30 Manila, not late.
        $recordId = $this->createCompletedSession('2026-01-05 01:00:00', '2026-01-05 03:30:00');
        $this->assertFalse(AttendanceRecord::findOrFail($recordId)->is_late);

        // Corrected to 09:30–19:16 Manila: 586 gross − 60 break = 526 → ceiling to 540 → 480 regular + 60 overtime.
        $firstCorrection = $this->postJson("/api/attendance/{$recordId}/corrections", $this->correctionPayload([
            'time_in_at' => '2026-01-05T01:30:00Z',
            'time_out_at' => '2026-01-05T11:16:00Z',
        ]))->assertCreated()->json('data.id');

        $this->postJson("/api/corrections/{$firstCorrection}/apply")
            ->assertOk()
            ->assertJsonPath('data.attendance_date', '2026-01-05')
            ->assertJsonPath('data.gross_minutes', 586)
            ->assertJsonPath('data.break_minutes', 60)
            ->assertJsonPath('data.net_minutes', 526)
            ->assertJsonPath('data.rendered_minutes', 540)
            ->assertJsonPath('data.regular_minutes', 480)
            ->assertJsonPath('data.overtime_minutes', 60)
            ->assertJsonPath('data.is_late', true)
            ->assertJsonPath('data.is_self_corrected', true)
            ->assertJsonPath('data.verification_status', 'unverified')
            ->assertJsonPath('data.policy_version', 2);

        // Second correction moves the session after local midnight into Jan 6 (00:30–02:00 Manila).
        $secondCorrection = $this->postJson("/api/attendance/{$recordId}/corrections", $this->correctionPayload([
            'time_in_at' => '2026-01-05T16:30:00Z',
            'time_out_at' => '2026-01-05T18:00:00Z',
        ]))->assertCreated()->json('data.id');

        $this->postJson("/api/corrections/{$secondCorrection}/apply")
            ->assertOk()
            ->assertJsonPath('data.attendance_date', '2026-01-06')
            ->assertJsonPath('data.gross_minutes', 90)
            ->assertJsonPath('data.break_minutes', 60)
            ->assertJsonPath('data.net_minutes', 30)
            ->assertJsonPath('data.rendered_minutes', 30)
            ->assertJsonPath('data.regular_minutes', 30)
            ->assertJsonPath('data.overtime_minutes', 0)
            // 00:30 local is before the 09:00 shift start, so not late.
            ->assertJsonPath('data.is_late', false)
            ->assertJsonPath('data.is_self_corrected', true)
            ->assertJsonPath('data.policy_version', 2);

        $record = AttendanceRecord::findOrFail($recordId);
        $this->assertSame('2026-01-06', $record->attendance_date->format('Y-m-d'));
        $this->assertSame(30, $record->rendered_minutes);
        $this->assertSame(2, AuditLog::where('action', 'correction.applied')->count());
    }

    public function test_fixed_policy_correction_ignores_submitted_breaks(): void
    {
        $this->actingAsStudent();
        $recordId = $this->createCompletedSession('2026-01-05 01:00:00', '2026-01-05 03:30:00');

        $correctionId = $this->postJson("/api/attendance/{$recordId}/corrections", $this->correctionPayload([
            'breaks' => [
                ['start_at' => '2026-01-05T03:00:00Z', 'end_at' => '2026-01-05T04:00:00Z'],
            ],
        ]))->assertCreated()->json('data.id');

        $this->assertNull(AttendanceCorrection::findOrFail($correctionId)->proposed_breaks);

        $this->postJson("/api/corrections/{$correctionId}/apply")
            ->assertOk()
            ->assertJsonPath('data.gross_minutes', 480)
            ->assertJsonPath('data.break_minutes', 60)
            ->assertJsonPath('data.rendered_minutes', 420)
            ->assertJsonCount(0, 'data.breaks');

        $this->assertDatabaseCount('attendance_breaks', 0);
    }

    public function test_manual_policy_correction_replaces_breaks_and_deducts_them(): void
    {
        $this->actingAsStudent();

        $this->putJson('/api/settings', $this->payloadFromActive(['break_policy' => 'manual']))
            ->assertOk()->assertJsonPath('data.active.version', 2);

        // Original session 09:00–17:00 Manila (480 gross, no breaks).
        $recordId = $this->createCompletedSession('2026-01-05 01:00:00', '2026-01-05 09:00:00');
        $this->assertSame(480, AttendanceRecord::findOrFail($recordId)->rendered_minutes);
        $this->assertDatabaseCount('attendance_breaks', 0);

        $request = $this->postJson("/api/attendance/{$recordId}/corrections", $this->correctionPayload([
            'time_in_at' => '2026-01-05T01:00:00Z',
            'time_out_at' => '2026-01-05T09:30:00Z',
            'breaks' => [
                ['start_at' => '2026-01-05T06:00:00Z', 'end_at' => '2026-01-05T06:15:00Z'],
                ['start_at' => '2026-01-05T03:00:00Z', 'end_at' => '2026-01-05T03:30:00Z'],
            ],
        ]))->assertCreated();

        $correctionId = $request->json('data.id');
        $this->assertCount(2, $request->json('data.proposed_breaks'));
        // Sorted by start time when stored.
        $this->assertSame($this->timestamp('2026-01-05 03:00:00'), $this->timestamp($request->json('data.proposed_breaks.0.start_at')));
        $this->assertSame($this->timestamp('2026-01-05 06:00:00'), $this->timestamp($request->json('data.proposed_breaks.1.start_at')));

        $applied = $this->postJson("/api/corrections/{$correctionId}/apply")->assertOk();

        // 510 gross − (30 + 15) breaks = 465 rendered.
        $applied->assertJsonPath('data.gross_minutes', 510)
            ->assertJsonPath('data.break_minutes', 45)
            ->assertJsonPath('data.net_minutes', 465)
            ->assertJsonPath('data.rendered_minutes', 465)
            ->assertJsonCount(2, 'data.breaks');

        $this->assertSame(2, AttendanceBreak::where('attendance_record_id', $recordId)->count());
        $this->assertSame(2, AttendanceBreak::where('attendance_record_id', $recordId)->whereNotNull('break_end_at')->count());

        // A later correction without breaks removes the old breaks entirely.
        $nextCorrection = $this->postJson("/api/attendance/{$recordId}/corrections", $this->correctionPayload([
            'time_in_at' => '2026-01-05T01:00:00Z',
            'time_out_at' => '2026-01-05T05:00:00Z',
            'reason' => 'Session actually ended early because of a power outage.',
        ]))->assertCreated()->json('data.id');

        $this->postJson("/api/corrections/{$nextCorrection}/apply")
            ->assertOk()
            ->assertJsonPath('data.gross_minutes', 240)
            ->assertJsonPath('data.break_minutes', 0)
            ->assertJsonPath('data.rendered_minutes', 240)
            ->assertJsonCount(0, 'data.breaks');

        $this->assertSame(0, AttendanceBreak::where('attendance_record_id', $recordId)->count());
    }

    public function test_manual_policy_correction_rejects_invalid_breaks(): void
    {
        $this->actingAsStudent();

        $this->putJson('/api/settings', $this->payloadFromActive(['break_policy' => 'manual']))->assertOk();
        $recordId = $this->createCompletedSession('2026-01-05 01:00:00', '2026-01-05 09:00:00');

        // Corrected interval will be 02:00–10:00 UTC.
        $cases = [
            'break before corrected time in' => [
                [['start_at' => '2026-01-05T01:00:00Z', 'end_at' => '2026-01-05T01:30:00Z']],
                'breaks',
            ],
            'break after corrected time out' => [
                [['start_at' => '2026-01-05T09:50:00Z', 'end_at' => '2026-01-05T10:10:00Z']],
                'breaks',
            ],
            'overlapping breaks' => [
                [
                    ['start_at' => '2026-01-05T03:00:00Z', 'end_at' => '2026-01-05T04:00:00Z'],
                    ['start_at' => '2026-01-05T03:30:00Z', 'end_at' => '2026-01-05T04:30:00Z'],
                ],
                'breaks',
            ],
        ];

        foreach ($cases as $label => [$breaks, $errorKey]) {
            $this->postJson("/api/attendance/{$recordId}/corrections", $this->correctionPayload(['breaks' => $breaks]))
                ->assertUnprocessable()
                ->assertJsonValidationErrors($errorKey);
        }

        // FormRequest-level break validation failures.
        $this->postJson("/api/attendance/{$recordId}/corrections", $this->correctionPayload([
            'breaks' => [['start_at' => '2026-01-05T04:00:00Z', 'end_at' => '2026-01-05T04:00:00Z']],
        ]))->assertUnprocessable()->assertJsonValidationErrors('breaks.0.end_at');

        $this->postJson("/api/attendance/{$recordId}/corrections", $this->correctionPayload([
            'breaks' => [['start_at' => 'not-a-date', 'end_at' => '2026-01-05T04:00:00Z']],
        ]))->assertUnprocessable()->assertJsonValidationErrors('breaks.0.start_at');

        $this->postJson("/api/attendance/{$recordId}/corrections", $this->correctionPayload([
            'breaks' => array_fill(0, 11, ['start_at' => '2026-01-05T03:00:00Z', 'end_at' => '2026-01-05T03:10:00Z']),
        ]))->assertUnprocessable()->assertJsonValidationErrors('breaks');

        $this->assertDatabaseCount('attendance_corrections', 0);
        $this->assertSame(480, AttendanceRecord::findOrFail($recordId)->rendered_minutes);

        // Adjacent (touching) breaks are valid and both deducted: 02:00–10:00 = 480 − 90 = 390.
        $valid = $this->postJson("/api/attendance/{$recordId}/corrections", $this->correctionPayload([
            'breaks' => [
                ['start_at' => '2026-01-05T03:00:00Z', 'end_at' => '2026-01-05T03:30:00Z'],
                ['start_at' => '2026-01-05T03:30:00Z', 'end_at' => '2026-01-05T04:30:00Z'],
            ],
        ]))->assertCreated();

        $this->postJson('/api/corrections/'.$valid->json('data.id').'/apply')
            ->assertOk()
            ->assertJsonPath('data.break_minutes', 90)
            ->assertJsonPath('data.rendered_minutes', 390);
    }

    public function test_users_cannot_review_another_users_correction(): void
    {
        $owner = $this->actingAsStudent();
        $recordId = $this->createCompletedSession('2026-01-05 01:00:00', '2026-01-05 03:30:00');
        $correctionId = $this->postJson("/api/attendance/{$recordId}/corrections", $this->correctionPayload())
            ->assertCreated()->json('data.id');

        $intruder = $this->makeUser();
        $this->actingAs($intruder, 'web');

        $this->getJson('/api/corrections')->assertOk()->assertJsonCount(0, 'data')->assertJsonPath('meta.total', 0);

        $this->postJson("/api/corrections/{$correctionId}/apply")->assertForbidden();
        $this->postJson("/api/corrections/{$correctionId}/reject")->assertForbidden();

        $correction = AttendanceCorrection::findOrFail($correctionId);
        $this->assertSame('pending', $correction->status);
        $this->assertNull($correction->reviewed_by);
        $this->assertSame(90, AttendanceRecord::findOrFail($recordId)->rendered_minutes);

        // The owner still sees and can review it.
        $this->actingAs($owner, 'web');
        $this->getJson('/api/corrections')->assertOk()->assertJsonCount(1, 'data');
        $this->postJson("/api/corrections/{$correctionId}/reject")->assertOk();
    }

    public function test_corrections_index_is_paginated_to_ten_per_page(): void
    {
        $this->actingAsStudent();
        $recordId = $this->createCompletedSession('2026-01-05 01:00:00', '2026-01-05 03:30:00');

        for ($i = 1; $i <= 11; $i++) {
            $this->postJson("/api/attendance/{$recordId}/corrections", $this->correctionPayload([
                'reason' => "Correction request number {$i} for pagination.",
            ]))->assertCreated();
        }

        $first = $this->getJson('/api/corrections')->assertOk();
        $first->assertJsonCount(10, 'data')
            ->assertJsonPath('meta.total', 11)
            ->assertJsonPath('meta.current_page', 1)
            ->assertJsonPath('meta.last_page', 2)
            ->assertJsonPath('data.0.reason', 'Correction request number 11 for pagination.');

        $second = $this->getJson('/api/corrections?page=2')->assertOk();
        $second->assertJsonCount(1, 'data')
            ->assertJsonPath('meta.current_page', 2)
            ->assertJsonPath('data.0.reason', 'Correction request number 1 for pagination.');
    }
}

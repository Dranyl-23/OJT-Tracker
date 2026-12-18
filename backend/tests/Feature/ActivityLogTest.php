<?php

namespace Tests\Feature;

use App\Models\ActivityLog;
use App\Models\AttendanceRecord;
use App\Models\AuditLog;
use App\Models\OjtPolicy;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class ActivityLogTest extends TestCase
{
    use RefreshDatabase;

    /**
     * @param  array<string, mixed>  $overrides
     * @return array<string, mixed>
     */
    private function activityPayload(array $overrides = []): array
    {
        return array_merge([
            'log_date' => '2026-01-05',
            'title' => 'Built the dashboard UI',
            'description' => 'Worked on progress ring and stat cards.',
            'duration_minutes' => 90,
            'attendance_record_id' => null,
        ], $overrides);
    }

    public function test_activity_can_be_logged_and_is_audited_without_affecting_duty_hours(): void
    {
        $user = $this->actingAsStudent();

        // A completed duty session worth 90 rendered minutes.
        $this->setNow('2026-01-05 01:00:00');
        $this->postJson('/api/attendance/time-in')->assertCreated();
        $this->setNow('2026-01-05 03:30:00');
        $recordId = $this->postJson('/api/attendance/time-out')->assertOk()->json('data.id');

        $before = $this->getJson('/api/dashboard')->assertOk()->json('data.progress');

        $created = $this->postJson('/api/activities', $this->activityPayload([
            'attendance_record_id' => $recordId,
        ]))->assertCreated();

        $created->assertJsonPath('data.log_date', '2026-01-05')
            ->assertJsonPath('data.title', 'Built the dashboard UI')
            ->assertJsonPath('data.description', 'Worked on progress ring and stat cards.')
            ->assertJsonPath('data.duration_minutes', 90)
            ->assertJsonPath('data.attendance_record_id', $recordId);

        $activityId = $created->json('data.id');
        $this->assertDatabaseHas('activity_logs', [
            'id' => $activityId,
            'user_id' => $user->id,
            'attendance_record_id' => $recordId,
            'title' => 'Built the dashboard UI',
        ]);

        $audit = AuditLog::where('action', 'activity.created')->sole();
        $this->assertNull($audit->before);
        $this->assertSame('Built the dashboard UI', $audit->after['title']);
        $this->assertSame(90, $audit->after['duration_minutes']);
        $this->assertSame(ActivityLog::class, $audit->auditable_type);
        $this->assertSame($activityId, $audit->auditable_id);

        $after = $this->getJson('/api/dashboard')->assertOk()->json('data.progress');
        $this->assertSame($before, $after);
        $this->assertSame(90, $after['rendered_minutes']);
        $this->assertSame(1, $after['sessions']);

        $record = $this->getJson("/api/attendance/{$recordId}")->assertOk()->json('data');
        $this->assertSame(90, $record['rendered_minutes']);
    }

    public function test_activity_validation_rules(): void
    {
        $user = $this->actingAsStudent();
        $otherUser = $this->makeUser();

        // A completed record owned by the other user (created directly for the ownership validation check).
        $otherRecordId = AttendanceRecord::create([
            'user_id' => $otherUser->id,
            'ojt_policy_id' => OjtPolicy::create([
                'user_id' => $otherUser->id,
                'version' => 1,
                'required_minutes' => 486 * 60,
                'start_date' => '2026-01-01',
                'workdays' => [1, 2, 3, 4, 5],
                'timezone' => 'Asia/Manila',
            ])->id,
            'attendance_date' => '2026-01-05',
            'time_in_at' => '2026-01-05 01:00:00',
            'time_out_at' => '2026-01-05 02:00:00',
            'status' => 'completed',
        ])->id;

        $cases = [
            'missing everything' => [[], ['log_date', 'title']],
            'bad date format' => [['log_date' => '01/05/2026'], ['log_date']],
            'invalid calendar date' => [['log_date' => '2026-13-40'], ['log_date']],
            'empty title' => [['title' => ''], ['title']],
            'title too long' => [['title' => str_repeat('t', 161)], ['title']],
            'description too long' => [['description' => str_repeat('d', 5001)], ['description']],
            'negative duration' => [['duration_minutes' => -1], ['duration_minutes']],
            'duration too large' => [['duration_minutes' => 1441], ['duration_minutes']],
            'duration not an integer' => [['duration_minutes' => 'ninety'], ['duration_minutes']],
            'unknown attendance record' => [['attendance_record_id' => 999999], ['attendance_record_id']],
            'another users attendance record' => [['attendance_record_id' => $otherRecordId], ['attendance_record_id']],
        ];

        foreach ($cases as [$overrides, $expectedErrors]) {
            $payload = $overrides === [] ? [] : $this->activityPayload($overrides);

            $this->postJson('/api/activities', $payload)
                ->assertUnprocessable()
                ->assertJsonValidationErrors($expectedErrors);
        }

        $this->assertDatabaseCount('activity_logs', 0);
        $this->assertSame(0, AuditLog::where('action', 'activity.created')->count());
    }

    public function test_activities_can_be_updated_and_deleted_with_audit_trail(): void
    {
        $user = $this->actingAsStudent();

        $id = $this->postJson('/api/activities', $this->activityPayload())->assertCreated()->json('data.id');

        $updated = $this->putJson("/api/activities/{$id}", [
            'log_date' => '2026-01-06',
            'title' => 'Fixed login validation',
            'description' => null,
            'duration_minutes' => null,
            'attendance_record_id' => null,
        ])->assertOk();

        $updated->assertJsonPath('data.log_date', '2026-01-06')
            ->assertJsonPath('data.title', 'Fixed login validation')
            ->assertJsonPath('data.description', null)
            ->assertJsonPath('data.duration_minutes', null);

        $updateAudit = AuditLog::where('action', 'activity.updated')->sole();
        $this->assertSame('Built the dashboard UI', $updateAudit->before['title']);
        $this->assertSame('2026-01-05', $updateAudit->before['log_date']);
        $this->assertSame('Fixed login validation', $updateAudit->after['title']);
        $this->assertSame('2026-01-06', $updateAudit->after['log_date']);

        $this->deleteJson("/api/activities/{$id}")->assertNoContent();
        $this->assertDatabaseMissing('activity_logs', ['id' => $id]);

        $deleteAudit = AuditLog::where('action', 'activity.deleted')->sole();
        $this->assertSame('Fixed login validation', $deleteAudit->before['title']);
        $this->assertNull($deleteAudit->after);

        $this->deleteJson("/api/activities/{$id}")->assertNotFound();
        $this->assertSame($user->id, $user->fresh()->id);
    }

    public function test_update_validation_rejects_invalid_payloads_without_changing_the_row(): void
    {
        $this->actingAsStudent();
        $id = $this->postJson('/api/activities', $this->activityPayload())->assertCreated()->json('data.id');

        $this->putJson("/api/activities/{$id}", ['title' => ''])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['log_date', 'title']);

        $this->putJson("/api/activities/{$id}", ['log_date' => 'bad-date', 'title' => 'Valid'])
            ->assertUnprocessable()
            ->assertJsonValidationErrors('log_date');

        $this->assertDatabaseHas('activity_logs', [
            'id' => $id,
            'title' => 'Built the dashboard UI',
            'log_date' => '2026-01-05',
        ]);
    }

    public function test_activities_list_is_scoped_filtered_ordered_and_paginated(): void
    {
        $this->actingAsStudent();

        $jan5 = $this->postJson('/api/activities', $this->activityPayload(['log_date' => '2026-01-05', 'title' => 'Jan 5 first']))->assertCreated()->json('data.id');
        $jan10 = $this->postJson('/api/activities', $this->activityPayload(['log_date' => '2026-01-10', 'title' => 'Jan 10']))->assertCreated()->json('data.id');
        $jan5b = $this->postJson('/api/activities', $this->activityPayload(['log_date' => '2026-01-05', 'title' => 'Jan 5 second']))->assertCreated()->json('data.id');
        $jan20 = $this->postJson('/api/activities', $this->activityPayload(['log_date' => '2026-01-20', 'title' => 'Jan 20']))->assertCreated()->json('data.id');

        $all = $this->getJson('/api/activities')->assertOk();
        $this->assertSame([$jan20, $jan10, $jan5b, $jan5], array_column($all->json('data'), 'id'));
        $all->assertJsonPath('meta.total', 4);

        $range = $this->getJson('/api/activities?from=2026-01-05&to=2026-01-10')->assertOk();
        $this->assertSame([$jan10, $jan5b, $jan5], array_column($range->json('data'), 'id'));
        $range->assertJsonPath('meta.total', 3);

        $fromOnly = $this->getJson('/api/activities?from=2026-01-20')->assertOk();
        $this->assertSame([$jan20], array_column($fromOnly->json('data'), 'id'));

        $toOnly = $this->getJson('/api/activities?to=2026-01-05')->assertOk();
        $this->assertSame([$jan5b, $jan5], array_column($toOnly->json('data'), 'id'));

        $paged = $this->getJson('/api/activities?per_page=5&page=1')->assertOk();
        $paged->assertJsonPath('meta.per_page', 5)->assertJsonPath('meta.total', 4);

        $this->getJson('/api/activities?from=2026-01-20&to=2026-01-05')
            ->assertUnprocessable()->assertJsonValidationErrors('to');

        $this->getJson('/api/activities?from=bad-date')
            ->assertUnprocessable()->assertJsonValidationErrors('from');

        $this->getJson('/api/activities?per_page=4')
            ->assertUnprocessable()->assertJsonValidationErrors('per_page');

        $this->getJson('/api/activities?per_page=51')
            ->assertUnprocessable()->assertJsonValidationErrors('per_page');

        // Another user sees none of these activities.
        $this->actingAs($this->makeUser(), 'web');
        $this->getJson('/api/activities')->assertOk()->assertJsonCount(0, 'data')->assertJsonPath('meta.total', 0);
    }

    public function test_users_cannot_update_or_delete_another_users_activity(): void
    {
        $owner = $this->actingAsStudent();
        $id = $this->postJson('/api/activities', $this->activityPayload())->assertCreated()->json('data.id');

        $this->actingAs($this->makeUser(), 'web');

        $this->putJson("/api/activities/{$id}", $this->activityPayload(['title' => 'Hijacked']))
            ->assertForbidden();
        $this->deleteJson("/api/activities/{$id}")->assertForbidden();

        $this->assertDatabaseHas('activity_logs', [
            'id' => $id,
            'user_id' => $owner->id,
            'title' => 'Built the dashboard UI',
        ]);
        $this->assertSame(0, AuditLog::where('action', 'activity.updated')->count());
        $this->assertSame(0, AuditLog::where('action', 'activity.deleted')->count());
    }

    public function test_deleting_a_linked_attendance_record_nulls_the_activity_link(): void
    {
        $this->actingAsStudent();

        $this->setNow('2026-01-05 01:00:00');
        $recordId = $this->postJson('/api/attendance/time-in')->assertCreated()->json('data.id');
        $this->setNow('2026-01-05 03:30:00');
        $this->postJson('/api/attendance/time-out')->assertOk();

        $activityId = $this->postJson('/api/activities', $this->activityPayload(['attendance_record_id' => $recordId]))
            ->assertCreated()->json('data.id');

        AttendanceRecord::findOrFail($recordId)->delete();

        $this->assertNull(ActivityLog::findOrFail($activityId)->attendance_record_id);
    }
}

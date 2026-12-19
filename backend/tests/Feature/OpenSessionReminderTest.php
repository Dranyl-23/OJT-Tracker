<?php

namespace Tests\Feature;

use App\Models\AttendanceRecord;
use App\Models\AuditLog;
use App\Notifications\QueuedOpenSessionReminder;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Notification;
use Tests\TestCase;

class OpenSessionReminderTest extends TestCase
{
    use RefreshDatabase;

    public function test_open_session_reminder_queues_once_after_shift_end_and_respects_user_preferences(): void
    {
        Notification::fake();

        $student = $this->actingAsStudent(['email' => 'intern-remind@example.com']);

        // Configure shift 09:00–17:00 Manila, reminder delay 30 min.
        $this->putJson('/api/settings', $this->payloadFromActive([
            'shift_start' => '09:00',
            'shift_end' => '17:00',
        ]))->assertOk();

        $this->putJson('/api/profile/reminders', [
            'open_session_reminder_enabled' => true,
            'open_session_reminder_minutes' => 30,
        ])->assertOk()
            ->assertJsonPath('data.open_session_reminder_enabled', true)
            ->assertJsonPath('data.open_session_reminder_minutes', 30);

        // Time in at 09:00 Manila (01:00 UTC on 2026-01-05).
        $this->setNow('2026-01-05 01:00:00');
        $recordId = $this->postJson('/api/attendance/time-in')->assertCreated()->json('data.id');

        // At 17:15 Manila (09:15 UTC): shift ended 15m ago, before 30m delay → no reminder yet.
        $this->setNow('2026-01-05 09:15:00');
        $this->artisan('ojt:send-open-session-reminders')->assertSuccessful();
        Notification::assertNothingSent();

        // At 17:35 Manila (09:35 UTC): past shift_end + 30m → one queued reminder + audit row.
        $this->setNow('2026-01-05 09:35:00');
        $this->artisan('ojt:send-open-session-reminders')->assertSuccessful();

        Notification::assertSentTo($student, QueuedOpenSessionReminder::class, function (QueuedOpenSessionReminder $notification) use ($student): bool {
            $this->assertInstanceOf(ShouldQueue::class, $notification);
            $mail = $notification->toMail($student);
            $html = (string) $mail->render();
            $this->assertStringContainsString('Still on duty?', $html);
            $this->assertStringContainsString('5:00 PM', $html);

            return true;
        });

        $this->assertNotNull(AttendanceRecord::findOrFail($recordId)->reminder_sent_at);
        $this->assertDatabaseHas('audit_logs', [
            'action' => 'attendance.reminder_sent',
            'auditable_id' => $recordId,
        ]);

        // Re-running command stays idempotent and never sends a duplicate email.
        Notification::fake();
        $this->setNow('2026-01-05 10:35:00');
        $this->artisan('ojt:send-open-session-reminders')->assertSuccessful();
        Notification::assertNothingSent();

        // Users who disable reminders are skipped, even on overnight shifts.
        $optOut = $this->makeUser([
            'email' => 'opt-out@example.com',
            'open_session_reminder_enabled' => false,
        ]);
        $this->actingAs($optOut, 'web');
        $this->putJson('/api/settings', $this->payloadFromActive([
            'shift_start' => '22:00',
            'shift_end' => '06:00',
        ]))->assertOk();

        $this->setNow('2026-01-05 14:00:00'); // 22:00 Manila
        $optOutRecordId = $this->postJson('/api/attendance/time-in')->assertCreated()->json('data.id');

        $this->setNow('2026-01-06 00:00:00'); // 08:00 Manila (past 06:00 overnight end)
        Notification::fake();
        $this->artisan('ojt:send-open-session-reminders')->assertSuccessful();
        Notification::assertNothingSent();
        $this->assertNull(AttendanceRecord::findOrFail($optOutRecordId)->reminder_sent_at);
        $this->assertSame(1, AuditLog::where('action', 'attendance.reminder_sent')->count());
    }
}

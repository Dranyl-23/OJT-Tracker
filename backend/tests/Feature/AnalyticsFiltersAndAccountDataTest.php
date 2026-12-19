<?php

namespace Tests\Feature;

use App\Models\AuditLog;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;
use ZipArchive;

class AnalyticsFiltersAndAccountDataTest extends TestCase
{
    use RefreshDatabase;

    private const TINY_JPEG_64 = '/9j/4AAQSkZJRgABAQAAAQABAAD/2wBDAAgGBgcGBQgHBwcJCQgKDBQNDAsLDBkSEw8UHRofHh0aHBwgJC4nICIsIxwcKDcpLDAxNDQ0Hyc5PTgyPC4zNDL/2wBDAQkJCQwLDBgNDRgyIRwhMjIyMjIyMjIyMjIyMjIyMjIyMjIyMjIyMjIyMjIyMjIyMjIyMjIyMjIyMjIyMjIyMjL/wAARCABAAEADASIAAhEBAxEB/8QAHwAAAQUBAQEBAQEAAAAAAAAAAAECAwQFBgcICQoL/8QAtRAAAgEDAwIEAwUFBAQAAAF9AQIDAAQRBRIhMUEGE1FhByJxFDKBkaEII0KxwRVS0fAkM2JyggkKFhcYGRolJicoKSo0NTY3ODk6Q0RFRkdISUpTVFVWV1hZWmNkZWZnaGlqc3R1dnd4eXqDhIWGh4iJipKTlJWWl5iZmqKjpKWmp6ipqrKztLW2t7i5usLDxMXGx8jJytLT1NXW19jZ2uHi4+Tl5ufo6erx8vP09fb3+Pn6/8QAHwEAAwEBAQEBAQEBAQAAAAAAAAECAwQFBgcICQoL/8QAtREAAgECBAQDBAcFBAQAAQJ3AAECAxEEBSExBhJBUQdhcRMiMoEIFEKRobHBCSMzUvAVYnLRChYkNOEl8RcYGRomJygpKjU2Nzg5OkNERUZHSElKU1RVVldYWVpjZGVmZ2hpanN0dXZ3eHl6goOEhYaHiImKkpOUlZaXmJmaoqOkpaanqKmqsrO0tba3uLm6wsPExcbHyMnK0tPU1dbX2Nna4uPk5ebn6Onq8vP09fb3+Pn6/9oADAMBAAIRAxEAPwDxGiiitjIKKKKACiiigAooooAKKKKACiiigAooooAKKKKACiiigAooooAKKKKACiiigAooooAKKKKACiiigAooooA//9k=';

    private function completeSession(string $inUtc, string $outUtc, ?string $remarks = null): int
    {
        $this->setNow($inUtc);
        $id = $this->postJson('/api/attendance/time-in')->assertCreated()->json('data.id');

        if ($remarks !== null) {
            $this->patchJson("/api/attendance/{$id}/remarks", ['remarks' => $remarks])->assertOk();
        }

        $this->setNow($outUtc);
        $this->postJson('/api/attendance/time-out')->assertOk();

        return $id;
    }

    public function test_dashboard_and_report_analytics_include_weekly_target_split_and_punctuality(): void
    {
        $this->actingAsStudent();
        $this->setNow('2026-01-05 00:00:00');

        $this->putJson('/api/settings', $this->payloadFromActive([
            'start_date' => '2026-01-05',
            'shift_start' => '08:00',
            'shift_end' => '17:00',
            'grace_minutes' => 10,
            'overtime_enabled' => true,
            'daily_regular_minutes' => 480,
            'workdays' => [1, 2, 3, 4, 5],
        ]))->assertOk();

        // Holiday on Wednesday reduces that week's scheduled target from 5 days (2400m) to 4 days (1920m).
        $this->putJson('/api/calendar/overrides', [
            'override_date' => '2026-01-07',
            'type' => 'holiday',
            'label' => 'Company Foundation Day',
        ])->assertCreated();

        // Mon Jan 5: 08:00-18:00 Manila (on time; 10h - 1h break = 540m rendered = 480m reg + 60m OT).
        $this->completeSession('2026-01-05 00:00:00', '2026-01-05 10:00:00');
        // Tue Jan 6: 08:25-17:25 Manila (25m late; 9h - 1h break = 480m reg + 0m OT).
        $this->completeSession('2026-01-06 00:25:00', '2026-01-06 09:25:00');
        // Thu Jan 8: open session must not count in analytics.
        $this->setNow('2026-01-08 00:00:00');
        $this->postJson('/api/attendance/time-in')->assertCreated();

        $dashboard = $this->getJson('/api/dashboard')->assertOk()->json('data.analytics');

        $this->assertTrue($dashboard['has_target_schedule']);
        $this->assertSame(480, $dashboard['scheduled_daily_minutes']);
        $this->assertCount(1, $dashboard['weeks']);
        $this->assertSame(1920, $dashboard['weeks'][0]['target_minutes']);
        $this->assertSame(1020, $dashboard['weeks'][0]['rendered_minutes']);
        $this->assertSame(960, $dashboard['weeks'][0]['regular_minutes']);
        $this->assertSame(60, $dashboard['weeks'][0]['overtime_minutes']);
        $this->assertEquals(53.1, $dashboard['weeks'][0]['attainment_percent']);
        $this->assertEquals(50.0, $dashboard['weeks'][0]['punctuality_percent']);
        $this->assertSame(960, $dashboard['split']['regular_minutes']);
        $this->assertSame(60, $dashboard['split']['overtime_minutes']);
        $this->assertSame(2, $dashboard['punctuality']['sessions']);
        $this->assertSame(1, $dashboard['punctuality']['on_time_sessions']);
        $this->assertSame(1, $dashboard['punctuality']['late_sessions']);
        $this->assertSame(25, $dashboard['punctuality']['avg_late_minutes']);
        $this->assertSame(0, $dashboard['punctuality']['current_streak']);

        $report = $this->getJson('/api/reports/summary?from=2026-01-05&to=2026-01-11')
            ->assertOk()
            ->json('data.analytics');

        $this->assertSame(1920, $report['weeks'][0]['target_minutes']);
        $this->assertSame(1020, $report['weeks'][0]['rendered_minutes']);
        $this->assertSame(25, $report['punctuality']['avg_late_minutes']);
    }

    public function test_attendance_and_activity_search_and_flag_filters_escape_wildcards(): void
    {
        $this->actingAsStudent();

        $this->putJson('/api/settings', $this->payloadFromActive([
            'start_date' => '2026-01-01',
            'shift_start' => '08:00',
            'shift_end' => '17:00',
            'grace_minutes' => 5,
        ]))->assertOk();

        // Late session with special % wildcard in remarks.
        $lateId = $this->completeSession('2026-01-05 00:20:00', '2026-01-05 09:20:00', 'Finished 100% SQL migration');
        // On-time session with plain remarks (plus 1000 so % escape is genuinely proven).
        $onTimeId = $this->completeSession('2026-01-06 00:00:00', '2026-01-06 09:00:00', 'Reviewed frontend 1000 layout');

        $this->postJson('/api/activities', [
            'log_date' => '2026-01-05',
            'title' => 'Built 100% coverage tests',
            'description' => 'SQL queries verified.',
        ])->assertCreated();

        $this->postJson('/api/activities', [
            'log_date' => '2026-01-07',
            'title' => 'UI layout pass',
            'description' => 'Adjusted mobile cards.',
        ])->assertCreated();

        $lateFiltered = $this->getJson('/api/attendance?flag=late')->assertOk()->json('data');
        $this->assertCount(1, $lateFiltered);
        $this->assertSame($lateId, $lateFiltered[0]['id']);

        $literalPercent = $this->getJson('/api/attendance?q='.urlencode('100%'))->assertOk()->json('data');
        $this->assertCount(1, $literalPercent);
        $this->assertSame($lateId, $literalPercent[0]['id']);

        $plainSearch = $this->getJson('/api/attendance?q=frontend')->assertOk()->json('data');
        $this->assertCount(1, $plainSearch);
        $this->assertSame($onTimeId, $plainSearch[0]['id']);

        $actFiltered = $this->getJson('/api/activities?from=2026-01-05&to=2026-01-06&q='.urlencode('100%'))
            ->assertOk()
            ->json('data');
        $this->assertCount(1, $actFiltered);
        $this->assertSame('Built 100% coverage tests', $actFiltered[0]['title']);
    }

    public function test_user_can_download_complete_self_service_archive_zip(): void
    {
        Storage::fake('local');
        config(['filesystems.avatar_disk' => 'local']);

        $user = $this->actingAsStudent(['name' => 'Archive Intern', 'email' => 'archive@example.com']);

        $this->putJson('/api/profile/student', [
            'student_no' => '2026-1001',
            'school' => 'State University',
            'course' => 'BSCS',
        ])->assertOk();

        $avatar = UploadedFile::fake()->createWithContent('avatar.jpg', (string) base64_decode(self::TINY_JPEG_64));
        $this->post('/api/profile/avatar', ['avatar' => $avatar])->assertOk();

        // Include formula-like remark to verify CSV formula neutralization in archive export.
        $sessionId = $this->completeSession('2026-01-05 00:00:00', '2026-01-05 09:00:00', '=SUM(1,2)');

        $this->postJson('/api/activities', [
            'log_date' => '2026-01-05',
            'title' => '+Formula title check',
            'attendance_record_id' => $sessionId,
        ])->assertCreated();

        $response = $this->get('/api/profile/export')->assertOk();
        $this->assertStringContainsString('application/zip', (string) $response->headers->get('Content-Type'));
        $file = $response->getFile();

        $zip = new ZipArchive;
        $this->assertTrue($zip->open($file->getPathname()) === true);

        $expectedEntries = [
            'manifest.json',
            'account.json',
            'student_profile.json',
            'terms.json',
            'policies.json',
            'calendar_overrides.json',
            'attendance_records.json',
            'attendance_records.csv',
            'activity_logs.json',
            'activity_logs.csv',
            'corrections.json',
            'audit_logs.json',
            'avatar.jpg',
        ];

        foreach ($expectedEntries as $entry) {
            $this->assertNotFalse($zip->locateName($entry), "Expected {$entry} inside personal ZIP archive.");
        }

        $account = json_decode((string) $zip->getFromName('account.json'), true);
        $this->assertSame('archive@example.com', $account['email']);
        $this->assertArrayNotHasKey('password', $account);

        $attendanceCsv = (string) $zip->getFromName('attendance_records.csv');
        $this->assertStringContainsString("'=SUM(1,2)", $attendanceCsv);

        $activitiesCsv = (string) $zip->getFromName('activity_logs.csv');
        $this->assertStringContainsString("'+Formula title check", $activitiesCsv);

        $zip->close();
        @unlink($file->getPathname());

        $this->assertDatabaseHas('audit_logs', [
            'user_id' => $user->id,
            'action' => 'profile.data_exported',
        ]);
    }

    public function test_account_deletion_requires_password_and_confirmation_and_erases_all_user_data(): void
    {
        Storage::fake('local');
        config(['filesystems.avatar_disk' => 'local']);

        $other = $this->actingAsStudent(['email' => 'keep@example.com']);
        $this->completeSession('2026-01-05 00:00:00', '2026-01-05 09:00:00', 'Keep this session');

        $victim = $this->actingAsStudent(['email' => 'erase@example.com']);
        $this->putJson('/api/profile/student', ['student_no' => 'ERASE-1'])->assertOk();
        $this->post('/api/profile/avatar', ['avatar' => UploadedFile::fake()->createWithContent('pic.jpg', (string) base64_decode(self::TINY_JPEG_64))])->assertOk();
        $sessionId = $this->completeSession('2026-01-06 00:00:00', '2026-01-06 09:00:00');
        $this->postJson("/api/attendance/{$sessionId}/corrections", [
            'time_in_at' => '2026-01-06T00:00:00Z',
            'time_out_at' => '2026-01-06T08:00:00Z',
            'reason' => 'Testing erasure cascades cleanly.',
        ])->assertCreated();
        $this->postJson('/api/activities', [
            'log_date' => '2026-01-06',
            'title' => 'Activity to erase',
        ])->assertCreated();
        $this->putJson('/api/calendar/overrides', [
            'override_date' => '2026-01-10',
            'type' => 'holiday',
            'label' => 'Holiday to erase',
        ])->assertCreated();

        // Wrong confirmation string fails cleanly without deleting user.
        $this->deleteJson('/api/profile', [
            'current_password' => 'password',
            'confirmation' => 'delete',
        ])->assertStatus(422)->assertJsonValidationErrors(['confirmation']);

        // Wrong password fails cleanly.
        $this->deleteJson('/api/profile', [
            'current_password' => 'wrong-password',
            'confirmation' => 'DELETE',
        ])->assertStatus(422)->assertJsonValidationErrors(['current_password']);

        $this->assertDatabaseHas('users', ['id' => $victim->id]);

        // Valid deletion succeeds and leaves zero orphaned records for victim.
        $this->deleteJson('/api/profile', [
            'current_password' => 'password',
            'confirmation' => 'DELETE',
        ])->assertOk();

        $this->assertGuest();
        $this->assertDatabaseMissing('users', ['id' => $victim->id]);
        $this->assertSame(0, DB::table('ojt_terms')->where('user_id', $victim->id)->count());
        $this->assertSame(0, DB::table('ojt_policies')->where('user_id', $victim->id)->count());
        $this->assertSame(0, DB::table('attendance_records')->where('user_id', $victim->id)->count());
        $this->assertSame(0, DB::table('attendance_corrections')->where('user_id', $victim->id)->count());
        $this->assertSame(0, DB::table('activity_logs')->where('user_id', $victim->id)->count());
        $this->assertSame(0, DB::table('calendar_overrides')->where('user_id', $victim->id)->count());
        $this->assertSame(0, DB::table('student_profiles')->where('user_id', $victim->id)->count());
        $this->assertSame(0, AuditLog::query()->where('user_id', $victim->id)->count());
        $this->assertSame([], Storage::disk('local')->allFiles("avatars/{$victim->id}"));

        // Unrelated user data remains untouched.
        $this->assertDatabaseHas('users', ['id' => $other->id]);
        $this->assertSame(1, DB::table('attendance_records')->where('user_id', $other->id)->count());
    }
}

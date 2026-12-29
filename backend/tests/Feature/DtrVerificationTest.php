<?php

namespace Tests\Feature;

use App\Models\ActivityLog;
use App\Models\AttendanceRecord;
use App\Models\DtrVerificationRequest;
use App\Models\OjtTerm;
use App\Models\StudentProfile;
use App\Models\User;
use App\Notifications\QueuedDtrVerificationCompleted;
use App\Notifications\QueuedSupervisorVerificationInvite;
use App\Services\AttendanceCorrectionService;
use App\Services\AttendanceReportService;
use App\Services\OjtPolicyService;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Notifications\AnonymousNotifiable;
use Illuminate\Support\Facades\Notification;
use Tests\TestCase;

class DtrVerificationTest extends TestCase
{
    use RefreshDatabase;

    private function seedCompletedSessions(User $user, array $dates): array
    {
        $policy = app(OjtPolicyService::class)->activeFor($user);
        $records = [];

        foreach ($dates as $date) {
            $in = CarbonImmutable::parse($date.' 08:00:00', 'Asia/Manila')->utc();
            $out = CarbonImmutable::parse($date.' 17:00:00', 'Asia/Manila')->utc();

            $records[] = AttendanceRecord::create([
                'user_id' => $user->id,
                'ojt_term_id' => $policy->ojt_term_id,
                'ojt_policy_id' => $policy->id,
                'attendance_date' => $date,
                'time_in_at' => $in,
                'time_out_at' => $out,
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
        }

        return [$policy, $records];
    }

    public function test_owner_can_create_and_revoke_verification_link_with_guards_and_optional_email(): void
    {
        Notification::fake();

        $student = $this->actingAsStudent(['name' => 'Juan Intern', 'email' => 'juan@example.com']);
        $other = $this->makeUser(['email' => 'other@example.com']);

        // 0 completed sessions in range -> 409.
        $this->postJson('/api/verifications', [
            'from' => '2026-02-01',
            'to' => '2026-02-15',
        ])
            ->assertStatus(409)
            ->assertJsonPath('code', 'no_completed_sessions_in_range');

        [$policy] = $this->seedCompletedSessions($student, ['2026-02-02', '2026-02-03']);

        // Creating link with send_email=true requires email (422).
        $this->postJson('/api/verifications', [
            'from' => '2026-02-01',
            'to' => '2026-02-15',
            'send_email' => true,
        ])->assertStatus(422);

        // Create link with supervisor email -> 201, raw URL returned once, hashed in DB, email queued.
        $created = $this->postJson('/api/verifications', [
            'from' => '2026-02-01',
            'to' => '2026-02-15',
            'expires_in_days' => 7,
            'expected_supervisor_name' => 'Engr. Maria Santos',
            'expected_supervisor_email' => 'supervisor@company.test',
            'send_email' => true,
        ])
            ->assertCreated()
            ->assertJsonPath('data.status', 'pending')
            ->assertJsonPath('data.sessions_count', 2)
            ->assertJsonPath('data.rendered_minutes', 960)
            ->assertJsonPath('email_dispatched', true);

        $url = (string) $created->json('verification_url');
        $rawToken = basename($url);
        $this->assertMatchesRegularExpression('/^[a-f0-9]{64}$/', $rawToken);

        /** @var DtrVerificationRequest $stored */
        $stored = DtrVerificationRequest::query()->firstOrFail();
        $this->assertNotSame($rawToken, $stored->token_hash);
        $this->assertSame(hash('sha256', $rawToken), $stored->token_hash);
        $this->assertArrayNotHasKey('token_hash', $created->json('data'));

        $this->assertDatabaseHas('audit_logs', [
            'action' => 'verification.link_created',
            'user_id' => $student->id,
            'auditable_id' => $stored->id,
        ]);

        Notification::assertSentTo(
            new AnonymousNotifiable,
            QueuedSupervisorVerificationInvite::class,
            fn (QueuedSupervisorVerificationInvite $n, array $channels, object $notifiable): bool => $notifiable->routes['mail'] === 'supervisor@company.test'
                && $n->referenceCode === $stored->reference_code
                && str_contains($n->verificationUrl, $rawToken),
        );

        // Another user cannot revoke this link.
        $this->actingAs($other, 'web');
        $this->postJson("/api/verifications/{$stored->id}/revoke")->assertForbidden();

        // Owner revokes link cleanly; second revoke returns 409.
        $this->actingAs($student, 'web');
        $this->postJson("/api/verifications/{$stored->id}/revoke")
            ->assertOk()
            ->assertJsonPath('data.status', 'revoked')
            ->assertJsonPath('data.effective_status', 'revoked');

        $this->assertDatabaseHas('audit_logs', [
            'action' => 'verification.link_revoked',
            'user_id' => $student->id,
            'auditable_id' => $stored->id,
        ]);

        $this->postJson("/api/verifications/{$stored->id}/revoke")
            ->assertStatus(409)
            ->assertJsonPath('code', 'verification_already_finalized');

        // Archived term blocks creating new verification links (409 term_archived).
        $term = OjtTerm::query()->findOrFail($policy->ojt_term_id);
        $this->postJson("/api/terms/{$term->id}/archive")->assertOk();
        $this->postJson('/api/verifications?term_id='.$term->id, [
            'from' => '2026-02-01',
            'to' => '2026-02-15',
        ])
            ->assertStatus(409)
            ->assertJsonPath('code', 'term_archived');
    }

    public function test_public_inspection_hides_student_email_and_enforces_expiry_and_tamper_snapshot(): void
    {
        $student = $this->actingAsStudent(['name' => 'Ana Trainee', 'email' => 'ana.private@example.com']);
        StudentProfile::create([
            'user_id' => $student->id,
            'student_no' => '2026-0042',
            'school' => 'State University',
            'course' => 'BSIT',
            'company' => 'Acme Tech Corp',
            'supervisor_name' => 'Engr. Reyes',
        ]);

        [$policy, $records] = $this->seedCompletedSessions($student, ['2026-03-02', '2026-03-03']);
        ActivityLog::create([
            'user_id' => $student->id,
            'ojt_term_id' => $policy->ojt_term_id,
            'attendance_record_id' => $records[0]->id,
            'log_date' => '2026-03-02',
            'title' => 'Built REST API tests',
            'description' => 'Added unit and feature tests for reporting.',
        ]);

        $created = $this->postJson('/api/verifications', [
            'from' => '2026-03-01',
            'to' => '2026-03-15',
        ])->assertCreated();
        $rawToken = basename((string) $created->json('verification_url'));

        // Switch to completely unauthenticated guest context.
        auth()->logout();

        $this->getJson('/api/verify-dtr/not-a-valid-token')->assertNotFound();

        $publicRes = $this->getJson("/api/verify-dtr/{$rawToken}")
            ->assertOk()
            ->assertJsonPath('data.effective_status', 'pending')
            ->assertJsonPath('data.is_stale', false)
            ->assertJsonPath('data.trainee.name', 'Ana Trainee')
            ->assertJsonPath('data.trainee.company', 'Acme Tech Corp')
            ->assertJsonPath('data.packet.totals.sessions', 2)
            ->assertJsonPath('data.packet.totals.activities_logged', 1);

        // Must never leak student email.
        $this->assertStringNotContainsString('ana.private@example.com', (string) $publicRes->getContent());

        // Student self-corrects one covered session AFTER link creation -> link becomes stale & sign-off blocked!
        $correctionService = app(AttendanceCorrectionService::class);
        $corr = $correctionService->requestCorrection($student, $records[0], [
            'time_in_at' => CarbonImmutable::parse('2026-03-02 08:15:00', 'Asia/Manila')->utc()->toIso8601ZuluString(),
            'time_out_at' => CarbonImmutable::parse('2026-03-02 17:15:00', 'Asia/Manila')->utc()->toIso8601ZuluString(),
            'reason' => 'Adjusted start time by 15 minutes.',
        ]);
        $correctionService->apply($student, $corr);

        $this->getJson("/api/verify-dtr/{$rawToken}")
            ->assertOk()
            ->assertJsonPath('data.is_stale', true);

        $this->postJson("/api/verify-dtr/{$rawToken}/decision", [
            'decision' => 'approve',
            'reviewer_name' => 'Engr. Reyes',
            'reviewer_title' => 'IT Supervisor',
            'attested' => true,
        ])
            ->assertStatus(409)
            ->assertJsonPath('code', 'verification_records_modified');

        // Fresh link created after correction, then backdated to expired -> blocked with 409 verification_expired.
        $this->actingAs($student, 'web');
        $created2 = $this->postJson('/api/verifications', [
            'from' => '2026-03-01',
            'to' => '2026-03-15',
        ])->assertCreated();
        $rawToken2 = basename((string) $created2->json('verification_url'));

        DtrVerificationRequest::query()
            ->where('id', $created2->json('data.id'))
            ->update(['expires_at' => now('UTC')->subMinute()]);

        auth()->logout();

        $this->getJson("/api/verify-dtr/{$rawToken2}")
            ->assertOk()
            ->assertJsonPath('data.effective_status', 'expired');

        $this->postJson("/api/verify-dtr/{$rawToken2}/decision", [
            'decision' => 'approve',
            'reviewer_name' => 'Engr. Reyes',
            'reviewer_title' => 'IT Supervisor',
            'attested' => true,
        ])
            ->assertStatus(409)
            ->assertJsonPath('code', 'verification_expired');
    }

    public function test_supervisor_approval_verifies_records_audits_notifies_stamps_pdf_and_resets_on_later_correction(): void
    {
        Notification::fake();

        $student = $this->actingAsStudent(['name' => 'Carlos Intern', 'email' => 'carlos@example.com']);
        [$policy, $records] = $this->seedCompletedSessions($student, ['2026-04-06', '2026-04-07']);

        $created = $this->postJson('/api/verifications', [
            'from' => '2026-04-01',
            'to' => '2026-04-15',
        ])->assertCreated();
        $rawToken = basename((string) $created->json('verification_url'));
        $referenceCode = (string) $created->json('data.reference_code');

        // Guest supervisor approves with zero login.
        auth()->logout();

        $this->postJson("/api/verify-dtr/{$rawToken}/decision", [
            'decision' => 'approve',
            'reviewer_name' => 'Engr. Elena Cruz',
            'reviewer_title' => 'Senior Engineering Manager',
            'reviewer_email' => 'elena.cruz@company.test',
            'reviewer_remarks' => 'Consistent attendance and strong weekly deliverables.',
            'attested' => true,
        ])
            ->assertOk()
            ->assertJsonPath('data.effective_status', 'approved')
            ->assertJsonPath('data.review.reviewer_name', 'Engr. Elena Cruz')
            ->assertJsonPath('data.review.reviewer_title', 'Senior Engineering Manager');

        // Covered attendance records are now verified with timestamp & link FK.
        foreach ($records as $record) {
            $fresh = $record->fresh();
            $this->assertSame('verified', $fresh->verification_status);
            $this->assertNotNull($fresh->verified_at);
            $this->assertSame((int) $created->json('data.id'), (int) $fresh->dtr_verification_request_id);
        }

        // Audit log records external supervisor sign-off with actor_id = null.
        $this->assertDatabaseHas('audit_logs', [
            'action' => 'verification.approved',
            'actor_id' => null,
            'user_id' => $student->id,
        ]);

        // Notifications sent to student and supervisor email copy.
        Notification::assertSentTo($student, QueuedDtrVerificationCompleted::class);
        Notification::assertSentTo(
            new AnonymousNotifiable,
            QueuedDtrVerificationCompleted::class,
            fn (QueuedDtrVerificationCompleted $n, array $channels, object $notifiable): bool => $notifiable->routes['mail'] === 'elena.cruz@company.test'
                && $n->isSupervisorCopy === true,
        );

        // Repeat sign-off attempt blocked with 409.
        $this->postJson("/api/verify-dtr/{$rawToken}/decision", [
            'decision' => 'approve',
            'reviewer_name' => 'Another Person',
            'reviewer_title' => 'Manager',
            'attested' => true,
        ])
            ->assertStatus(409)
            ->assertJsonPath('code', 'verification_already_finalized');

        // Student views report summary & PH DTR PDF -> verified state & digital stamp rendered!
        $this->actingAs($student, 'web');

        $this->getJson('/api/reports/summary?from=2026-04-01&to=2026-04-15')
            ->assertOk()
            ->assertJsonPath('data.verification.state', 'verified')
            ->assertJsonPath('data.verification.verified_sessions', 2)
            ->assertJsonPath('data.verification.certificates.0.reference_code', $referenceCode)
            ->assertJsonPath('data.rows.0.verification_status', 'verified');

        $packet = app(AttendanceReportService::class)->documentPacket($student, '2026-04-01', '2026-04-15');
        $renderedHtml = view('reports.ph_dtr_pdf', ['packet' => $packet, 'user' => $student])->render();
        $this->assertStringContainsString('Digitally Verified by Supervisor', $renderedHtml);
        $this->assertStringContainsString($referenceCode, $renderedHtml);
        $this->assertStringContainsString('Engr. Elena Cruz', $renderedHtml);
        $this->assertStringContainsString('Consistent attendance and strong weekly deliverables.', $renderedHtml);

        $pdfResponse = $this->get('/api/reports/export?format=pdf&template=ph_dtr&from=2026-04-01&to=2026-04-15')
            ->assertOk();
        $this->assertStringStartsWith('%PDF-', (string) $pdfResponse->getContent());

        // Later self-correction on one verified session automatically resets THAT session to unverified!
        $correctionService = app(AttendanceCorrectionService::class);
        $corr = $correctionService->requestCorrection($student, $records[0], [
            'time_in_at' => CarbonImmutable::parse('2026-04-06 08:05:00', 'Asia/Manila')->utc()->toIso8601ZuluString(),
            'time_out_at' => CarbonImmutable::parse('2026-04-06 17:05:00', 'Asia/Manila')->utc()->toIso8601ZuluString(),
            'reason' => 'Post-verification edit test.',
        ]);
        $correctionService->apply($student, $corr);

        $edited = $records[0]->fresh();
        $this->assertSame('unverified', $edited->verification_status);
        $this->assertNull($edited->verified_at);
        $this->assertNull($edited->dtr_verification_request_id);
        $this->assertSame('verified', $records[1]->fresh()->verification_status);

        $this->getJson('/api/reports/summary?from=2026-04-01&to=2026-04-15')
            ->assertOk()
            ->assertJsonPath('data.verification.state', 'partial')
            ->assertJsonPath('data.verification.verified_sessions', 1)
            ->assertJsonPath('data.verification.total_sessions', 2);
    }

    public function test_supervisor_rejection_requires_remarks_audits_and_leaves_records_unverified(): void
    {
        Notification::fake();

        $student = $this->actingAsStudent(['email' => 'return.test@example.com']);
        [, $records] = $this->seedCompletedSessions($student, ['2026-05-04']);

        $created = $this->postJson('/api/verifications', [
            'from' => '2026-05-01',
            'to' => '2026-05-15',
        ])->assertCreated();
        $rawToken = basename((string) $created->json('verification_url'));

        auth()->logout();

        // Missing remarks on reject -> 422.
        $this->postJson("/api/verify-dtr/{$rawToken}/decision", [
            'decision' => 'reject',
            'reviewer_name' => 'Ms. Lim',
            'reviewer_title' => 'OJT Coordinator',
            'attested' => true,
        ])
            ->assertStatus(422)
            ->assertJsonValidationErrors(['reviewer_remarks']);

        // Reject with remarks -> 200, status rejected, attendance remains unverified.
        $this->postJson("/api/verify-dtr/{$rawToken}/decision", [
            'decision' => 'reject',
            'reviewer_name' => 'Ms. Lim',
            'reviewer_title' => 'OJT Coordinator',
            'reviewer_remarks' => 'Please verify your May 4 time-out entry.',
            'attested' => true,
        ])
            ->assertOk()
            ->assertJsonPath('data.effective_status', 'rejected')
            ->assertJsonPath('data.review.reviewer_remarks', 'Please verify your May 4 time-out entry.');

        $this->assertSame('unverified', $records[0]->fresh()->verification_status);
        $this->assertDatabaseHas('audit_logs', [
            'action' => 'verification.rejected',
            'actor_id' => null,
            'user_id' => $student->id,
        ]);

        Notification::assertSentTo($student, QueuedDtrVerificationCompleted::class);
    }
}

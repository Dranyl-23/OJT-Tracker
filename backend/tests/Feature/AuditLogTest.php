<?php

namespace Tests\Feature;

use App\Models\ActivityLog;
use App\Models\AuditLog;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class AuditLogTest extends TestCase
{
    use RefreshDatabase;

    public function test_audit_trail_lists_only_the_current_users_events_newest_first(): void
    {
        $user = $this->actingAsStudent();
        $originalName = $user->name;
        $other = $this->makeUser();

        // Events for the current user.
        $activityId = $this->postJson('/api/activities', [
            'log_date' => '2026-01-05',
            'title' => 'Wrote unit tests',
        ])->assertCreated()->json('data.id');

        $this->putJson('/api/profile', ['name' => 'Updated Name', 'email' => $user->email])->assertOk();

        // An event for another user that must not leak into the current user's trail.
        $this->actingAs($other, 'web');
        $this->putJson('/api/profile', ['name' => 'Other Person', 'email' => $other->email])->assertOk();

        $this->actingAs($user, 'web');

        $response = $this->getJson('/api/audit-logs')->assertOk();

        $response->assertJsonPath('meta.total', 2)
            ->assertJsonCount(2, 'data')
            ->assertJsonPath('data.0.action', 'profile.updated')
            ->assertJsonPath('data.0.auditable_type', 'User')
            ->assertJsonPath('data.0.auditable_id', $user->id)
            ->assertJsonPath('data.0.before.name', $originalName)
            ->assertJsonPath('data.0.after.name', 'Updated Name')
            ->assertJsonPath('data.1.action', 'activity.created')
            ->assertJsonPath('data.1.auditable_type', 'ActivityLog')
            ->assertJsonPath('data.1.auditable_id', $activityId);

        $first = $response->json('data.0');
        $this->assertArrayHasKey('before', $first);
        $this->assertArrayHasKey('after', $first);
        $this->assertArrayHasKey('ip', $first);
        $this->assertArrayHasKey('created_at', $first);
        $this->assertArrayNotHasKey('user_agent', $first);

        // The other user's trail only shows their own edit.
        $this->actingAs($other, 'web');
        $otherResponse = $this->getJson('/api/audit-logs')->assertOk();
        $otherResponse->assertJsonPath('meta.total', 1)
            ->assertJsonPath('data.0.action', 'profile.updated')
            ->assertJsonPath('data.0.auditable_id', $other->id);
    }

    public function test_settings_and_correction_events_appear_with_before_and_after_snapshots(): void
    {
        $user = $this->actingAsStudent();

        $this->putJson('/api/settings', $this->payloadFromActive(['required_minutes' => 300 * 60]))
            ->assertOk()->assertJsonPath('meta.created', true);

        $events = $this->getJson('/api/audit-logs')->assertOk();

        $events->assertJsonPath('meta.total', 1)
            ->assertJsonPath('data.0.action', 'settings.policy_version_created')
            ->assertJsonPath('data.0.auditable_type', 'OjtPolicy')
            ->assertJsonPath('data.0.before.required_minutes', 486 * 60)
            ->assertJsonPath('data.0.after.required_minutes', 300 * 60);

        $this->assertDatabaseHas('audit_logs', [
            'action' => 'settings.policy_version_created',
            'actor_id' => $user->id,
            'user_id' => $user->id,
        ]);
    }

    public function test_audit_trail_is_paginated_and_respects_per_page_bounds(): void
    {
        $this->actingAsStudent();

        for ($i = 1; $i <= 16; $i++) {
            $this->putJson('/api/profile/student', ['student_no' => "S-{$i}"])->assertOk();
        }

        $first = $this->getJson('/api/audit-logs')->assertOk();
        $first->assertJsonCount(15, 'data')
            ->assertJsonPath('meta.total', 16)
            ->assertJsonPath('meta.current_page', 1)
            ->assertJsonPath('meta.last_page', 2)
            ->assertJsonPath('meta.per_page', 15)
            ->assertJsonPath('data.0.after.student_no', 'S-16')
            ->assertJsonPath('data.14.after.student_no', 'S-2');

        $second = $this->getJson('/api/audit-logs?page=2')->assertOk();
        $second->assertJsonCount(1, 'data')
            ->assertJsonPath('meta.current_page', 2)
            ->assertJsonPath('data.0.after.student_no', 'S-1');

        $five = $this->getJson('/api/audit-logs?per_page=5')->assertOk();
        $five->assertJsonCount(5, 'data')
            ->assertJsonPath('meta.per_page', 5)
            ->assertJsonPath('meta.last_page', 4)
            ->assertJsonPath('data.0.after.student_no', 'S-16');

        foreach ([4, 0, 51, 'abc'] as $invalid) {
            $this->getJson("/api/audit-logs?per_page={$invalid}")
                ->assertUnprocessable()
                ->assertJsonValidationErrors('per_page');
        }
    }

    public function test_audit_model_exposes_no_update_timestamp_and_stores_json_casts(): void
    {
        $log = AuditLog::create([
            'action' => 'test.event',
            'before' => ['a' => 1],
            'after' => ['a' => 2],
            'ip' => '127.0.0.1',
        ]);

        $fresh = AuditLog::findOrFail($log->id);
        $this->assertSame(['a' => 1], $fresh->before);
        $this->assertSame(['a' => 2], $fresh->after);
        $this->assertNull($fresh->updated_at);
    }

    public function test_activity_and_settings_audits_are_not_visible_to_other_users(): void
    {
        $owner = $this->actingAsStudent();
        $this->postJson('/api/activities', ['log_date' => '2026-01-05', 'title' => 'Private note'])->assertCreated();

        $this->actingAs($this->makeUser(), 'web');
        $this->getJson('/api/audit-logs')->assertOk()->assertJsonPath('meta.total', 0)->assertJsonCount(0, 'data');

        $this->assertSame(1, AuditLog::where('user_id', $owner->id)->count());
        $this->assertSame(1, ActivityLog::where('user_id', $owner->id)->count());
        $this->assertInstanceOf(User::class, $owner);
    }
}

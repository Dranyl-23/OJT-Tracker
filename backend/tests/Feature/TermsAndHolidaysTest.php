<?php

namespace Tests\Feature;

use App\Models\AttendanceRecord;
use App\Models\CalendarOverride;
use App\Models\OjtTerm;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class TermsAndHolidaysTest extends TestCase
{
    use RefreshDatabase;

    public function test_user_can_create_switch_archive_and_reopen_isolated_ojt_terms(): void
    {
        $student = $this->actingAsStudent();
        $other = $this->makeUser(['email' => 'other-term@example.com']);

        // Record 1 completed session + activity log in initial Term 1.
        $this->setNow('2026-01-05 01:00:00');
        $term1SessionId = $this->postJson('/api/attendance/time-in')->assertCreated()->json('data.id');
        $this->setNow('2026-01-05 05:00:00'); // 240 gross - 60 fixed = 180 rendered
        $this->postJson('/api/attendance/time-out')->assertOk();

        $this->postJson('/api/activities', [
            'log_date' => '2026-01-05',
            'title' => 'Practicum 1 kickoff',
        ])->assertCreated();

        $termsList = $this->getJson('/api/terms')->assertOk();
        $termsList->assertJsonCount(1, 'data');
        $term1Id = $termsList->json('data.0.id');
        $this->assertSame('OJT Term 1', $termsList->json('data.0.name'));
        $this->assertTrue($termsList->json('data.0.is_active'));
        $this->assertSame(180, $termsList->json('data.0.rendered_minutes'));

        // Creating Practicum 2 activates it with its own policy/hours/logs.
        $createTerm2 = $this->postJson('/api/terms', [
            'name' => 'Practicum 2',
            'code' => 'OJT-2',
            'company' => 'Beta Systems',
            'supervisor_name' => 'Engr. Reyes',
            'required_minutes' => 300 * 60,
            'make_active' => true,
        ])->assertCreated();

        $term2Id = $createTerm2->json('data.id');
        $this->assertSame('Practicum 2', $createTerm2->json('data.name'));
        $this->assertTrue($createTerm2->json('data.is_active'));

        // Active term dashboard & attendance are completely isolated from Term 1.
        $this->getJson('/api/dashboard')
            ->assertOk()
            ->assertJsonPath('data.term.id', $term2Id)
            ->assertJsonPath('data.progress.required_minutes', 300 * 60)
            ->assertJsonPath('data.progress.rendered_minutes', 0)
            ->assertJsonPath('data.progress.sessions', 0);

        $this->getJson('/api/attendance')
            ->assertOk()
            ->assertJsonCount(0, 'data');

        $this->getJson('/api/activities')
            ->assertOk()
            ->assertJsonCount(0, 'data');

        // Inspecting Term 1 via X-OJT-Term or query returns Term 1's isolated hours & records.
        $this->withHeaders(['X-OJT-Term' => (string) $term1Id])
            ->getJson('/api/dashboard')
            ->assertOk()
            ->assertJsonPath('data.term.id', $term1Id)
            ->assertJsonPath('data.progress.rendered_minutes', 180)
            ->assertJsonPath('data.progress.sessions', 1);
        $this->withoutHeader('X-OJT-Term');

        // Open a session in Term 2 → archiving Term 2 is blocked until timed out.
        $this->setNow('2026-02-02 01:00:00');
        $this->postJson('/api/attendance/time-in')
            ->assertCreated()
            ->assertJsonPath('data.ojt_term_id', $term2Id);
        $this->postJson("/api/terms/{$term2Id}/archive")
            ->assertStatus(409)
            ->assertJsonPath('code', 'term_has_open_session');

        // Finish session in Term 2, then archive Term 1 cleanly.
        $this->setNow('2026-02-02 04:00:00');
        $this->postJson('/api/attendance/time-out')->assertOk();

        $this->postJson("/api/terms/{$term1Id}/archive")
            ->assertOk()
            ->assertJsonPath('data.is_archived', true)
            ->assertJsonPath('data.is_active', false);

        // Reads on archived Term 1 still succeed (dashboard, reports, CSV export), while mutations fail 409.
        $this->withHeaders(['X-OJT-Term' => (string) $term1Id])
            ->getJson('/api/reports/summary?from=2026-01-01&to=2026-01-31')
            ->assertOk()
            ->assertJsonPath('data.term_id', $term1Id)
            ->assertJsonPath('data.totals.rendered_minutes', 180);

        $this->postJson('/api/attendance/time-in')
            ->assertStatus(409)
            ->assertJsonPath('code', 'term_archived');

        $this->postJson('/api/activities', ['log_date' => '2026-01-06', 'title' => 'Blocked log'])
            ->assertStatus(409)
            ->assertJsonPath('code', 'term_archived');

        $this->patchJson("/api/attendance/{$term1SessionId}/remarks", ['remarks' => 'Blocked remark'])
            ->assertStatus(409)
            ->assertJsonPath('code', 'term_archived');
        $this->withoutHeader('X-OJT-Term');

        // Reopening restores write access & switching works cleanly.
        $this->postJson("/api/terms/{$term1Id}/reopen")
            ->assertOk()
            ->assertJsonPath('data.is_archived', false);

        $this->postJson("/api/terms/{$term1Id}/activate")
            ->assertOk()
            ->assertJsonPath('data.is_active', true);

        // Cross-user isolation: another student cannot read or archive $student's term.
        $this->actingAs($other, 'web');
        $this->getJson("/api/dashboard?term_id={$term1Id}")->assertNotFound();
        $this->postJson("/api/terms/{$term1Id}/archive")->assertForbidden();
        $this->postJson("/api/terms/{$term2Id}/activate")->assertForbidden();

        // Confirm records stay properly scoped in DB.
        $this->assertSame(1, AttendanceRecord::where('user_id', $student->id)->where('ojt_term_id', $term1Id)->count());
        $this->assertSame(1, AttendanceRecord::where('user_id', $student->id)->where('ojt_term_id', $term2Id)->count());
        $this->assertTrue(OjtTerm::whereKey($term1Id)->exists());
    }

    public function test_calendar_overrides_render_and_shift_completion_projection_with_ownership(): void
    {
        // Freeze on Friday Jan 2, 2026 10:00 Asia/Manila (02:00 UTC).
        $this->setNow('2026-01-02 02:00:00');
        $owner = $this->actingAsStudent();
        $other = $this->makeUser(['email' => 'calendar-other@example.com']);

        // Configure schedule so 840 minutes needed (2 workdays of 420m each).
        $this->putJson('/api/settings', $this->payloadFromActive([
            'required_minutes' => 840,
            'shift_start' => '09:00',
            'shift_end' => '17:00',
            'workdays' => [1, 2, 3, 4, 5],
            'fixed_break_minutes' => 60,
            'breaks_deductible' => true,
        ]))->assertOk();

        // Without holidays: Jan 5 (Mon) and Jan 6 (Tue) → projected 2026-01-06.
        $this->getJson('/api/dashboard')
            ->assertOk()
            ->assertJsonPath('data.estimate.projected_date', '2026-01-06');

        // Mark Jan 5 as holiday and Jan 6 as weather suspension.
        $holiday = $this->putJson('/api/calendar/overrides', [
            'override_date' => '2026-01-05',
            'type' => 'holiday',
            'label' => 'Founding Day',
            'notes' => 'Office closed',
        ])->assertCreated();
        $holidayId = $holiday->json('data.id');

        $this->putJson('/api/calendar/overrides', [
            'override_date' => '2026-01-06',
            'type' => 'suspended',
            'label' => 'Typhoon Signal #2',
        ])->assertCreated();

        // Upserting same date updates in place (200) without duplicate row.
        $this->putJson('/api/calendar/overrides', [
            'override_date' => '2026-01-05',
            'type' => 'holiday',
            'label' => 'Company Founding Day',
            'notes' => 'Updated note',
        ])->assertOk()->assertJsonPath('data.id', $holidayId);

        $this->assertSame(2, CalendarOverride::where('user_id', $owner->id)->count());

        // Calendar response includes overrides keyed by date.
        $this->getJson('/api/calendar?month=2026-01')
            ->assertOk()
            ->assertJsonPath('data.overrides.2026-01-05.label', 'Company Founding Day')
            ->assertJsonPath('data.overrides.2026-01-06.type', 'suspended');

        // Projection now skips Jan 5 & Jan 6, pushing completion to Jan 8 (Wed + Thu).
        $this->getJson('/api/dashboard')
            ->assertOk()
            ->assertJsonPath('data.estimate.projected_date', '2026-01-08')
            ->assertJsonPath('data.estimate.skipped_overrides', 2);

        // Other user cannot delete owner's calendar override.
        $this->actingAs($other, 'web');
        $this->deleteJson("/api/calendar/overrides/{$holidayId}")->assertForbidden();

        // Owner deletes one override → projection pulls back to Jan 7.
        $this->actingAs($owner, 'web');
        $this->deleteJson("/api/calendar/overrides/{$holidayId}")->assertNoContent();
        $this->getJson('/api/dashboard')
            ->assertOk()
            ->assertJsonPath('data.estimate.projected_date', '2026-01-07')
            ->assertJsonPath('data.estimate.skipped_overrides', 1);
    }

    public function test_new_ojt_term_resets_prior_rendered_minutes_unless_explicitly_provided(): void
    {
        $this->actingAsStudent();

        // Term 1 carries over 200h (12000m) prior rendered hours.
        $this->putJson('/api/settings', $this->payloadFromActive([
            'prior_rendered_minutes' => 12000,
        ]))->assertOk();

        // Creating Term 2 without prior_rendered_minutes must NOT copy Term 1's prior balance.
        $term2 = $this->postJson('/api/terms', [
            'name' => 'Practicum 2',
            'required_minutes' => 300 * 60,
            'make_active' => true,
        ])->assertCreated();

        $term2->assertJsonPath('data.prior_rendered_minutes', 0)
            ->assertJsonPath('data.rendered_minutes', 0);

        $this->getJson('/api/dashboard')
            ->assertOk()
            ->assertJsonPath('data.progress.prior_rendered_minutes', 0)
            ->assertJsonPath('data.progress.rendered_minutes', 0);

        // Creating Term 3 with explicit prior_rendered_minutes applies it cleanly on creation.
        $term3 = $this->postJson('/api/terms', [
            'name' => 'Practicum 3',
            'required_minutes' => 240 * 60,
            'prior_rendered_minutes' => 3000,
            'make_active' => true,
        ])->assertCreated();

        $term3->assertJsonPath('data.prior_rendered_minutes', 3000)
            ->assertJsonPath('data.rendered_minutes', 3000);

        $termsList = $this->getJson('/api/terms')->assertOk()->json('data');
        $byName = collect($termsList)->keyBy('name');
        $this->assertSame(12000, $byName['OJT Term 1']['rendered_minutes']);
        $this->assertSame(12000, $byName['OJT Term 1']['prior_rendered_minutes']);
        $this->assertSame(0, $byName['Practicum 2']['rendered_minutes']);
        $this->assertSame(3000, $byName['Practicum 3']['rendered_minutes']);
        $this->assertSame(3000, $byName['Practicum 3']['prior_rendered_minutes']);
    }
}

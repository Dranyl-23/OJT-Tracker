<?php

namespace Tests\Feature;

use App\Services\OjtPolicyService;
use App\Services\OjtProgressService;
use App\Services\OjtTermService;
use App\Services\ProgressCacheService;
use Illuminate\Contracts\Cache\Repository;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Mockery;
use RuntimeException;
use Tests\TestCase;

class ProgressCachingTest extends TestCase
{
    use RefreshDatabase;

    public function test_progress_summary_caches_aggregates_and_overrides_without_repeat_sum_queries(): void
    {
        $user = $this->actingAsStudent();
        $term = app(OjtTermService::class)->activeFor($user);
        $cacheHelper = app(ProgressCacheService::class);
        $progress = app(OjtProgressService::class);

        $this->setNow('2026-01-05 00:00:00');
        $this->postJson('/api/attendance/time-in')->assertCreated();
        $this->setNow('2026-01-05 09:00:00');
        $this->postJson('/api/attendance/time-out')->assertOk();

        $totalsKey = $cacheHelper->totalsKey($user->id, $term->id);
        $overridesKey = $cacheHelper->overridesKey($user->id, $term->id);
        $this->assertFalse(Cache::has($totalsKey));

        DB::flushQueryLog();
        DB::enableQueryLog();

        $first = $progress->summary($user, $term);
        $firstQueries = array_map(fn (array $q) => strtolower($q['query']), DB::getQueryLog());
        $this->assertSame(480, $first['rendered_minutes']);
        $this->assertTrue(Cache::has($totalsKey));
        $this->assertTrue(Cache::has($overridesKey));
        $this->assertNotEmpty(array_filter($firstQueries, fn (string $sql) => str_contains($sql, 'sum(rendered_minutes)')));

        DB::flushQueryLog();
        $second = $progress->summary($user, $term);
        $secondQueries = array_map(fn (array $q) => strtolower($q['query']), DB::getQueryLog());
        DB::disableQueryLog();

        $this->assertSame($first['rendered_minutes'], $second['rendered_minutes']);
        $this->assertEmpty(array_filter($secondQueries, fn (string $sql) => str_contains($sql, 'sum(rendered_minutes)')));
        $this->assertEmpty(array_filter($secondQueries, fn (string $sql) => str_contains($sql, 'calendar_overrides')));
    }

    public function test_progress_cache_invalidates_across_attendance_breaks_corrections_settings_and_overrides(): void
    {
        $user = $this->actingAsStudent();
        $term = app(OjtTermService::class)->activeFor($user);
        $cacheHelper = app(ProgressCacheService::class);

        app(OjtPolicyService::class)->saveVersion($user, $this->policyPayload([
            'required_minutes' => 6000,
            'break_policy' => 'manual',
            'fixed_break_minutes' => 0,
            'shift_start' => '08:00',
            'shift_end' => '17:00',
        ]), $term);

        $totalsKey = $cacheHelper->totalsKey($user->id, $term->id);
        $overridesKey = $cacheHelper->overridesKey($user->id, $term->id);

        // Prime cache cleanly.
        $this->setNow('2026-01-05 00:00:00');
        $this->getJson('/api/dashboard')->assertOk()->assertJsonPath('data.progress.rendered_minutes', 0);
        $this->assertTrue(Cache::has($totalsKey));

        // Time in invalidates cache.
        $timeIn = $this->postJson('/api/attendance/time-in')->assertCreated()->json('data');
        $this->assertFalse(Cache::has($totalsKey));

        // Re-prime, then break start & break end invalidate cache.
        $this->getJson('/api/dashboard')->assertOk();
        $this->assertTrue(Cache::has($totalsKey));

        $this->setNow('2026-01-05 04:00:00');
        $break = $this->postJson("/api/attendance/{$timeIn['id']}/breaks")->assertCreated()->json('data');
        $this->assertFalse(Cache::has($totalsKey));

        $this->getJson('/api/dashboard')->assertOk();
        $this->assertTrue(Cache::has($totalsKey));

        $this->setNow('2026-01-05 05:00:00');
        $this->patchJson("/api/attendance/breaks/{$break['id']}/end")->assertOk();
        $this->assertFalse(Cache::has($totalsKey));

        // Re-prime, then Time Out invalidates cache and dashboard reflects 480 minutes.
        $this->getJson('/api/dashboard')->assertOk()->assertJsonPath('data.progress.rendered_minutes', 0);
        $this->assertTrue(Cache::has($totalsKey));

        $this->setNow('2026-01-05 09:00:00');
        $this->postJson('/api/attendance/time-out')->assertOk();
        $this->assertFalse(Cache::has($totalsKey));

        $this->getJson('/api/dashboard')->assertOk()->assertJsonPath('data.progress.rendered_minutes', 480);
        $this->assertTrue(Cache::has($totalsKey));

        // Correction apply invalidates cache and updates rendered minutes (+60m -> 540).
        $correctionToApply = $this->postJson("/api/attendance/{$timeIn['id']}/corrections", [
            'time_in_at' => '2026-01-05T00:00:00Z',
            'time_out_at' => '2026-01-05T10:00:00Z',
            'reason' => 'Stayed an extra hour for handoff',
            'breaks' => [
                ['start_at' => '2026-01-05T04:00:00Z', 'end_at' => '2026-01-05T05:00:00Z'],
            ],
        ])->assertCreated()->json('data');

        $this->postJson("/api/corrections/{$correctionToApply['id']}/apply")->assertOk();
        $this->assertFalse(Cache::has($totalsKey));
        $this->getJson('/api/dashboard')->assertOk()->assertJsonPath('data.progress.rendered_minutes', 540);
        $this->assertTrue(Cache::has($totalsKey));

        // Correction reject also invalidates cache cleanly.
        $correctionToReject = $this->postJson("/api/attendance/{$timeIn['id']}/corrections", [
            'time_in_at' => '2026-01-05T00:00:00Z',
            'time_out_at' => '2026-01-05T11:00:00Z',
            'reason' => 'Typo entry to reject',
            'breaks' => [
                ['start_at' => '2026-01-05T04:00:00Z', 'end_at' => '2026-01-05T05:00:00Z'],
            ],
        ])->assertCreated()->json('data');

        $this->postJson("/api/corrections/{$correctionToReject['id']}/reject")->assertOk();
        $this->assertFalse(Cache::has($totalsKey));

        // Policy update invalidates cache and immediately refreshes required / remaining totals.
        $this->getJson('/api/dashboard')->assertOk();
        $this->assertTrue(Cache::has($totalsKey));

        $this->putJson('/api/settings', $this->policyPayload([
            'required_minutes' => 1200,
            'break_policy' => 'manual',
            'fixed_break_minutes' => 0,
            'shift_start' => '08:00',
            'shift_end' => '17:00',
        ]))->assertOk();
        $this->assertFalse(Cache::has($totalsKey));

        $dashAfterSettings = $this->getJson('/api/dashboard')->assertOk()->json('data');
        $this->assertSame(1200, $dashAfterSettings['progress']['required_minutes']);
        $this->assertSame(660, $dashAfterSettings['progress']['remaining_minutes']);
        $projectedBeforeOverride = $dashAfterSettings['estimate']['projected_date'];

        // Calendar override upsert + delete invalidates cached overrides and updates estimate date.
        $override = $this->putJson('/api/calendar/overrides', [
            'override_date' => $projectedBeforeOverride,
            'type' => 'holiday',
            'label' => 'Public Holiday',
        ])->assertCreated()->json('data');

        $this->assertFalse(Cache::has($overridesKey));
        $dashWithHoliday = $this->getJson('/api/dashboard')->assertOk()->json('data');
        $this->assertNotSame($projectedBeforeOverride, $dashWithHoliday['estimate']['projected_date']);

        $this->deleteJson("/api/calendar/overrides/{$override['id']}")->assertNoContent();
        $this->assertFalse(Cache::has($overridesKey));
        $dashAfterDelete = $this->getJson('/api/dashboard')->assertOk()->json('data');
        $this->assertSame($projectedBeforeOverride, $dashAfterDelete['estimate']['projected_date']);
    }

    public function test_estimate_stays_live_across_midnight_while_aggregates_remain_cached(): void
    {
        $user = $this->actingAsStudent();
        $term = app(OjtTermService::class)->activeFor($user);
        $progress = app(OjtProgressService::class);

        app(OjtPolicyService::class)->saveVersion($user, $this->policyPayload([
            'required_minutes' => 960,
            'start_date' => '2026-01-01',
            'workdays' => [1, 2, 3, 4, 5],
            'shift_start' => '08:00',
            'shift_end' => '17:00',
            'break_policy' => 'fixed',
            'fixed_break_minutes' => 60,
            'timezone' => 'Asia/Manila',
        ]), $term);

        // Work Monday 2026-01-05 (08:00-17:00 Asia/Manila -> 00:00-09:00 UTC)
        $this->setNow('2026-01-05 00:00:00');
        $this->postJson('/api/attendance/time-in')->assertCreated();
        $this->setNow('2026-01-05 09:00:00');
        $this->postJson('/api/attendance/time-out')->assertOk();

        // 23:50 Asia/Manila on Mon 2026-01-05 (= 15:50 UTC) -> projects from Tue 2026-01-06
        $this->setNow('2026-01-05 15:50:00');
        $beforeMidnight = $progress->summary($user, $term);
        $this->assertSame('2026-01-06', $beforeMidnight['estimate']['projected_date']);

        // Cross midnight to 00:10 Asia/Manila on Tue 2026-01-06 (= 16:10 UTC)
        $this->setNow('2026-01-05 16:10:00');
        DB::flushQueryLog();
        DB::enableQueryLog();
        $afterMidnight = $progress->summary($user, $term);
        $queries = array_map(fn (array $q) => strtolower($q['query']), DB::getQueryLog());
        DB::disableQueryLog();

        $this->assertSame(480, $afterMidnight['rendered_minutes']);
        $this->assertSame('2026-01-07', $afterMidnight['estimate']['projected_date']);
        $this->assertEmpty(array_filter($queries, fn (string $sql) => str_contains($sql, 'sum(rendered_minutes)')));
    }

    public function test_progress_summary_falls_back_to_database_when_cache_store_fails(): void
    {
        $user = $this->actingAsStudent();
        $term = app(OjtTermService::class)->activeFor($user);

        $this->setNow('2026-01-05 00:00:00');
        $this->postJson('/api/attendance/time-in')->assertCreated();
        $this->setNow('2026-01-05 09:00:00');
        $this->postJson('/api/attendance/time-out')->assertOk();

        $brokenCache = Mockery::mock(Repository::class);
        $brokenCache->shouldReceive('get')->andThrow(new RuntimeException('Redis connection timed out'));
        $brokenCache->shouldReceive('put')->andThrow(new RuntimeException('Redis connection timed out'));
        $brokenCache->shouldReceive('forget')->andThrow(new RuntimeException('Redis connection timed out'));

        Cache::swap($brokenCache);

        $summary = app(OjtProgressService::class)->summary($user, $term);
        $this->assertSame(480, $summary['rendered_minutes']);
        $this->assertSame(1, $summary['sessions']);
    }
}

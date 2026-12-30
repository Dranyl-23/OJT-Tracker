<?php

namespace Tests\Unit;

use App\Models\OjtPolicy;
use App\Services\OjtPolicyService;
use App\Services\OjtProgressService;
use Carbon\Carbon;
use Carbon\CarbonImmutable;
use PHPUnit\Framework\TestCase;

class OjtProgressServiceTest extends TestCase
{
    private OjtProgressService $progress;

    protected function setUp(): void
    {
        parent::setUp();
        $this->progress = new OjtProgressService(new OjtPolicyService);
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        CarbonImmutable::setTestNow();

        parent::tearDown();
    }

    public function test_requirement_already_met_returns_already_met_estimate(): void
    {
        $estimate = $this->progress->estimate($this->policy(), 0);

        $this->assertTrue($estimate['available']);
        $this->assertTrue($estimate['already_met']);
        $this->assertNull($estimate['projected_date']);
        $this->assertSame(0, $estimate['workdays_needed']);
        $this->assertSame([], $estimate['assumptions']);
    }

    public function test_negative_remaining_also_counts_as_already_met(): void
    {
        $estimate = $this->progress->estimate($this->policy(), -120);

        $this->assertTrue($estimate['already_met']);
        $this->assertSame(0, $estimate['workdays_needed']);
    }

    public function test_estimate_unavailable_without_shift_or_workdays(): void
    {
        foreach ([
            ['shift_start' => null, 'shift_end' => null],
            ['shift_start' => '09:00', 'shift_end' => null],
            ['workdays' => []],
        ] as $overrides) {
            $estimate = $this->progress->estimate($this->policy($overrides), 600);

            $this->assertFalse($estimate['available']);
            $this->assertFalse($estimate['already_met']);
            $this->assertNull($estimate['projected_date']);
            $this->assertNull($estimate['workdays_needed']);
            $this->assertStringContainsString('Settings', $estimate['reason']);
        }
    }

    public function test_projection_skips_non_workdays(): void
    {
        // Friday 10:00 in Manila.
        $this->freeze('2026-01-02 10:00:00');
        $policy = $this->policy(['version' => 3]);

        // 09:00–17:00 = 480 min, minus 60 fixed break = 420 per day.
        $estimate = $this->progress->estimate($policy, 840);

        $this->assertTrue($estimate['available']);
        $this->assertFalse($estimate['already_met']);
        $this->assertSame(420, $estimate['minutes_per_day']);
        $this->assertSame(2, $estimate['workdays_needed']);
        // Jan 3 (Sat) and Jan 4 (Sun) are skipped → Mon Jan 5, Tue Jan 6.
        $this->assertSame('2026-01-06', $estimate['projected_date']);
        $this->assertCount(4, $estimate['assumptions']);
        $this->assertStringContainsString('Mon, Tue, Wed, Thu, Fri', $estimate['assumptions'][1]);
        $this->assertStringContainsString('policy version v3', $estimate['assumptions'][2]);
        $this->assertStringContainsString('no absences, holidays, or extra overtime', $estimate['assumptions'][1]);
    }

    public function test_projection_of_single_remaining_workday_lands_on_next_workday(): void
    {
        // Friday → next workday is Monday.
        $this->freeze('2026-01-02 10:00:00');

        $estimate = $this->progress->estimate($this->policy(), 400);

        $this->assertSame(1, $estimate['workdays_needed']);
        $this->assertSame('2026-01-05', $estimate['projected_date']);
    }

    public function test_non_deductible_break_does_not_reduce_minutes_per_day(): void
    {
        $this->freeze('2026-01-02 10:00:00');

        $estimate = $this->progress->estimate(
            $this->policy(['breaks_deductible' => false]),
            960,
        );

        $this->assertSame(480, $estimate['minutes_per_day']);
        $this->assertSame(2, $estimate['workdays_needed']);
        $this->assertSame('2026-01-06', $estimate['projected_date']);
    }

    public function test_manual_break_policy_does_not_assume_fixed_deduction(): void
    {
        $this->freeze('2026-01-02 10:00:00');

        $estimate = $this->progress->estimate(
            $this->policy(['break_policy' => 'manual', 'fixed_break_minutes' => 60]),
            480,
        );

        $this->assertSame(480, $estimate['minutes_per_day']);
        $this->assertSame(1, $estimate['workdays_needed']);
        $this->assertSame('2026-01-05', $estimate['projected_date']);
    }

    public function test_projection_never_starts_before_policy_start_date(): void
    {
        $this->freeze('2026-01-02 10:00:00');
        $policy = $this->policy(['start_date' => '2026-02-02']); // Monday

        $estimate = $this->progress->estimate($policy, 420);

        $this->assertSame(1, $estimate['workdays_needed']);
        $this->assertSame('2026-02-02', $estimate['projected_date']);
        $this->assertStringContainsString('Projects from 2026-02-02', $estimate['assumptions'][2]);
    }

    public function test_overnight_shift_and_weekend_workdays_are_supported(): void
    {
        // Friday Jan 2, 2026.
        $this->freeze('2026-01-02 10:00:00');
        $policy = $this->policy([
            'shift_start' => '22:00',
            'shift_end' => '06:00',
            'workdays' => [6, 7],
            'fixed_break_minutes' => 60,
        ]);

        // 22:00–06:00 = 480 min, minus 60 = 420 per day. Next workday is Saturday Jan 3.
        $estimate = $this->progress->estimate($policy, 420);

        $this->assertSame(420, $estimate['minutes_per_day']);
        $this->assertSame('2026-01-03', $estimate['projected_date']);
        $this->assertStringContainsString('Sat, Sun', $estimate['assumptions'][1]);
    }

    public function test_shift_with_no_countable_minutes_is_unavailable(): void
    {
        $this->freeze('2026-01-02 10:00:00');
        $policy = $this->policy([
            'shift_start' => '09:00',
            'shift_end' => '09:30',
            'fixed_break_minutes' => 60,
        ]);

        $estimate = $this->progress->estimate($policy, 420);

        $this->assertFalse($estimate['available']);
        $this->assertNull($estimate['minutes_per_day']);
        $this->assertNull($estimate['projected_date']);
        $this->assertStringContainsString('no countable minutes', $estimate['reason']);
    }

    public function test_projection_beyond_ten_years_is_unavailable(): void
    {
        $this->freeze('2026-01-02 10:00:00');

        // 5000 workdays at 420 minutes/day exceeds the 3660-day search window.
        $estimate = $this->progress->estimate($this->policy(), 420 * 5000);

        $this->assertFalse($estimate['available']);
        $this->assertSame(5000, $estimate['workdays_needed']);
        $this->assertNull($estimate['projected_date']);
        $this->assertStringContainsString('exceeds ten years', $estimate['reason']);
    }

    public function test_estimate_uses_policy_timezone_for_today(): void
    {
        // 2026-01-02 17:00 UTC is already 2026-01-03 01:00 in Manila (Saturday).
        $this->freeze('2026-01-02 17:00:00');
        $policy = $this->policy(['workdays' => [1, 2, 3, 4, 5], 'shift_start' => '09:00', 'shift_end' => '17:00']);

        // First projected day is Sunday Jan 4 → skipped → Monday Jan 5.
        $estimate = $this->progress->estimate($policy, 400);

        $this->assertSame('2026-01-05', $estimate['projected_date']);
    }

    public function test_projection_skips_excluded_holiday_and_suspension_dates(): void
    {
        // Friday Jan 2, 2026. Next Mon Jan 5 is a holiday, Tue Jan 6 is suspended → Jan 7 & Jan 8 count.
        $this->freeze('2026-01-02 10:00:00');

        $estimate = $this->progress->estimate($this->policy(), 840, [
            '2026-01-05' => 'Special Non-Working Holiday',
            '2026-01-06' => 'Weather Suspension',
        ]);

        $this->assertTrue($estimate['available']);
        $this->assertSame(2, $estimate['workdays_needed']);
        $this->assertSame(2, $estimate['skipped_overrides']);
        $this->assertSame('2026-01-08', $estimate['projected_date']);
        $this->assertStringContainsString('Skips 2 marked holiday', $estimate['assumptions'][3]);
    }

    public function test_projection_notes_prior_carried_over_hours_when_present(): void
    {
        $this->freeze('2026-01-02 10:00:00');
        $policy = $this->policy(['prior_rendered_minutes' => 12630, 'version' => 2]);

        $estimate = $this->progress->estimate($policy, 420);

        $this->assertTrue($estimate['available']);
        $this->assertCount(5, $estimate['assumptions']);
        $this->assertStringContainsString('210h 30m of prior carried-over hours', $estimate['assumptions'][4]);
        $this->assertStringContainsString('policy v2', $estimate['assumptions'][4]);
    }

    private function freeze(string $utcDateTime): void
    {
        $now = CarbonImmutable::parse($utcDateTime, 'UTC');
        Carbon::setTestNow($now);
        CarbonImmutable::setTestNow($now);
    }

    /**
     * @param  array<string, mixed>  $overrides
     */
    private function policy(array $overrides = []): OjtPolicy
    {
        $policy = new OjtPolicy(array_merge([
            'required_minutes' => 486 * 60,
            'start_date' => '2026-01-01',
            'target_end_date' => null,
            'workdays' => [1, 2, 3, 4, 5],
            'shift_start' => '09:00',
            'shift_end' => '17:00',
            'timezone' => 'Asia/Manila',
            'break_policy' => 'fixed',
            'fixed_break_minutes' => 60,
            'breaks_deductible' => true,
            'grace_minutes' => 0,
            'rounding_mode' => 'none',
            'rounding_increment_minutes' => 15,
            'daily_regular_minutes' => 480,
            'overtime_enabled' => false,
        ], $overrides));
        $policy->version = (int) ($overrides['version'] ?? 1);

        return $policy;
    }
}

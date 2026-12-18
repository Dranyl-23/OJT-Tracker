<?php

namespace Tests\Unit;

use App\Models\AttendanceBreak;
use App\Models\OjtPolicy;
use App\Services\DutyHoursCalculatorService;
use Carbon\CarbonImmutable;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

class DutyHoursCalculatorServiceTest extends TestCase
{
    private DutyHoursCalculatorService $calculator;

    protected function setUp(): void
    {
        parent::setUp();
        $this->calculator = new DutyHoursCalculatorService;
    }

    public function test_fixed_break_is_deducted_from_gross_minutes(): void
    {
        $policy = $this->policy();
        $result = $this->calculator->calculate(
            $policy,
            CarbonImmutable::parse('2026-01-05 01:00:00', 'UTC'),
            CarbonImmutable::parse('2026-01-05 09:30:00', 'UTC'),
        );

        $this->assertSame([
            'gross_minutes' => 510,
            'break_minutes' => 60,
            'net_minutes' => 450,
            'rendered_minutes' => 450,
            'regular_minutes' => 450,
            'overtime_minutes' => 0,
        ], $result);
    }

    public function test_fixed_break_is_capped_at_gross_minutes(): void
    {
        $result = $this->calculator->calculate(
            $this->policy(),
            CarbonImmutable::parse('2026-01-05 01:00:00', 'UTC'),
            CarbonImmutable::parse('2026-01-05 01:30:00', 'UTC'),
        );

        $this->assertSame(30, $result['gross_minutes']);
        $this->assertSame(30, $result['break_minutes']);
        $this->assertSame(0, $result['net_minutes']);
        $this->assertSame(0, $result['rendered_minutes']);
    }

    public function test_non_deductible_breaks_do_not_reduce_rendered_time(): void
    {
        $result = $this->calculator->calculate(
            $this->policy(['breaks_deductible' => false]),
            CarbonImmutable::parse('2026-01-05 01:00:00', 'UTC'),
            CarbonImmutable::parse('2026-01-05 09:30:00', 'UTC'),
        );

        $this->assertSame(510, $result['gross_minutes']);
        $this->assertSame(0, $result['break_minutes']);
        $this->assertSame(510, $result['net_minutes']);
        $this->assertSame(510, $result['rendered_minutes']);
    }

    public function test_break_policy_none_ignores_fixed_break_minutes(): void
    {
        $result = $this->calculator->calculate(
            $this->policy(['break_policy' => 'none', 'fixed_break_minutes' => 60]),
            CarbonImmutable::parse('2026-01-05 01:00:00', 'UTC'),
            CarbonImmutable::parse('2026-01-05 09:30:00', 'UTC'),
        );

        $this->assertSame(0, $result['break_minutes']);
        $this->assertSame(510, $result['rendered_minutes']);
    }

    public function test_manual_breaks_are_summed_from_array_pairs(): void
    {
        $policy = $this->policy(['break_policy' => 'manual', 'fixed_break_minutes' => 60]);

        $result = $this->calculator->calculate(
            $policy,
            CarbonImmutable::parse('2026-01-05 01:00:00', 'UTC'),
            CarbonImmutable::parse('2026-01-05 09:00:00', 'UTC'),
            [
                ['start' => '2026-01-05 03:00:00', 'end' => '2026-01-05 03:40:00'],
                ['start' => '2026-01-05 06:00:00', 'end' => '2026-01-05 06:20:00'],
                // Open or zero-length breaks are ignored.
                ['start' => '2026-01-05 07:00:00', 'end' => null],
                ['start' => '2026-01-05 07:00:00', 'end' => '2026-01-05 07:00:00'],
            ],
        );

        $this->assertSame(480, $result['gross_minutes']);
        $this->assertSame(60, $result['break_minutes']);
        $this->assertSame(420, $result['net_minutes']);
        $this->assertSame(420, $result['rendered_minutes']);
    }

    public function test_manual_breaks_are_summed_from_attendance_break_models(): void
    {
        $policy = $this->policy(['break_policy' => 'manual']);

        $breakClass = new class(['break_start_at' => CarbonImmutable::parse('2026-01-05 02:00:00', 'UTC'), 'break_end_at' => CarbonImmutable::parse('2026-01-05 02:25:30', 'UTC')]) extends AttendanceBreak
        {
            protected $dateFormat = 'Y-m-d H:i:s';
        };
        $className = $breakClass::class;

        $breaks = [
            $breakClass,
            new $className([
                'break_start_at' => CarbonImmutable::parse('2026-01-05 05:00:00', 'UTC'),
                'break_end_at' => CarbonImmutable::parse('2026-01-05 05:10:00', 'UTC'),
            ]),
        ];

        $result = $this->calculator->calculate(
            $policy,
            CarbonImmutable::parse('2026-01-05 01:00:00', 'UTC'),
            CarbonImmutable::parse('2026-01-05 09:00:00', 'UTC'),
            $breaks,
        );

        // 25m30s truncates to 25 whole minutes; total 35.
        $this->assertSame(35, $result['break_minutes']);
        $this->assertSame(445, $result['rendered_minutes']);
    }

    public function test_manual_breaks_are_ignored_when_breaks_are_not_deductible(): void
    {
        $policy = $this->policy(['break_policy' => 'manual', 'breaks_deductible' => false]);

        $result = $this->calculator->calculate(
            $policy,
            CarbonImmutable::parse('2026-01-05 01:00:00', 'UTC'),
            CarbonImmutable::parse('2026-01-05 09:00:00', 'UTC'),
            [['start' => '2026-01-05 03:00:00', 'end' => '2026-01-05 04:00:00']],
        );

        $this->assertSame(0, $result['break_minutes']);
        $this->assertSame(480, $result['rendered_minutes']);
    }

    public function test_manual_breaks_cannot_exceed_gross_minutes(): void
    {
        $policy = $this->policy(['break_policy' => 'manual']);

        $result = $this->calculator->calculate(
            $policy,
            CarbonImmutable::parse('2026-01-05 01:00:00', 'UTC'),
            CarbonImmutable::parse('2026-01-05 01:30:00', 'UTC'),
            [
                ['start' => '2026-01-05 01:00:00', 'end' => '2026-01-05 01:20:00'],
                ['start' => '2026-01-05 01:20:00', 'end' => '2026-01-05 01:30:00'],
            ],
        );

        $this->assertSame(30, $result['break_minutes']);
        $this->assertSame(0, $result['net_minutes']);
        $this->assertSame(0, $result['rendered_minutes']);
    }

    public function test_seconds_are_truncated_to_whole_minutes(): void
    {
        $result = $this->calculator->calculate(
            $this->policy(['break_policy' => 'none']),
            CarbonImmutable::parse('2026-01-05 01:00:00', 'UTC'),
            CarbonImmutable::parse('2026-01-05 01:05:59', 'UTC'),
        );

        $this->assertSame(5, $result['gross_minutes']);
        $this->assertSame(5, $result['rendered_minutes']);
    }

    /**
     * @return array<string, array{0: string, 1: int, 2: int}>
     */
    public static function roundingProvider(): array
    {
        // [mode, gross minutes (with 60 fixed break), expected rendered]
        return [
            'none keeps exact net' => ['none', 503, 443],
            'floor rounds down' => ['floor', 509, 435],
            'floor leaves exact multiple untouched' => ['floor', 510, 450],
            'floor on short session rounds to zero' => ['floor', 70, 0],
            'nearest rounds down below half' => ['nearest', 502, 435],
            'nearest rounds up at half' => ['nearest', 503, 450],
            'nearest rounds up above half' => ['nearest', 518, 465],
            'ceiling rounds up' => ['ceiling', 501, 450],
            'ceiling leaves exact multiple untouched' => ['ceiling', 510, 450],
        ];
    }

    #[DataProvider('roundingProvider')]
    public function test_rounding_modes_apply_after_break_deduction(string $mode, int $grossMinutes, int $expectedRendered): void
    {
        $policy = $this->policy([
            'rounding_mode' => $mode,
            'rounding_increment_minutes' => 15,
        ]);

        $timeIn = CarbonImmutable::parse('2026-01-05 01:00:00', 'UTC');

        $result = $this->calculator->calculate($policy, $timeIn, $timeIn->addMinutes($grossMinutes));

        $this->assertSame($grossMinutes, $result['gross_minutes']);
        $this->assertSame(60, $result['break_minutes']);
        $this->assertSame($expectedRendered, $result['rendered_minutes']);
        $this->assertSame($expectedRendered, $result['regular_minutes']);
        $this->assertSame(0, $result['overtime_minutes']);
    }

    public function test_rounding_increment_below_one_falls_back_to_one_minute(): void
    {
        $policy = $this->policy([
            'break_policy' => 'none',
            'rounding_mode' => 'ceiling',
            'rounding_increment_minutes' => 0,
        ]);

        $result = $this->calculator->calculate(
            $policy,
            CarbonImmutable::parse('2026-01-05 01:00:00', 'UTC'),
            CarbonImmutable::parse('2026-01-05 01:07:20', 'UTC'),
        );

        $this->assertSame(7, $result['rendered_minutes']);
    }

    public function test_overtime_disabled_counts_everything_as_regular(): void
    {
        $policy = $this->policy([
            'break_policy' => 'none',
            'overtime_enabled' => false,
            'daily_regular_minutes' => 480,
        ]);

        $result = $this->calculator->calculate(
            $policy,
            CarbonImmutable::parse('2026-01-05 01:00:00', 'UTC'),
            CarbonImmutable::parse('2026-01-05 11:30:00', 'UTC'),
        );

        $this->assertSame(630, $result['rendered_minutes']);
        $this->assertSame(630, $result['regular_minutes']);
        $this->assertSame(0, $result['overtime_minutes']);
    }

    public function test_overtime_enabled_splits_minutes_at_daily_regular_threshold(): void
    {
        $policy = $this->policy([
            'break_policy' => 'none',
            'overtime_enabled' => true,
            'daily_regular_minutes' => 480,
        ]);

        $result = $this->calculator->calculate(
            $policy,
            CarbonImmutable::parse('2026-01-05 01:00:00', 'UTC'),
            CarbonImmutable::parse('2026-01-05 11:30:00', 'UTC'),
        );

        $this->assertSame(630, $result['rendered_minutes']);
        $this->assertSame(480, $result['regular_minutes']);
        $this->assertSame(150, $result['overtime_minutes']);
    }

    public function test_overtime_threshold_is_applied_after_rounding(): void
    {
        $policy = $this->policy([
            'break_policy' => 'none',
            'overtime_enabled' => true,
            'daily_regular_minutes' => 480,
            'rounding_mode' => 'ceiling',
            'rounding_increment_minutes' => 15,
        ]);

        // 481 minutes net → ceiling to 495 → 480 regular + 15 overtime.
        $result = $this->calculator->calculate(
            $policy,
            CarbonImmutable::parse('2026-01-05 01:00:00', 'UTC'),
            CarbonImmutable::parse('2026-01-05 09:01:00', 'UTC'),
        );

        $this->assertSame(495, $result['rendered_minutes']);
        $this->assertSame(480, $result['regular_minutes']);
        $this->assertSame(15, $result['overtime_minutes']);
    }

    public function test_exactly_daily_regular_threshold_has_no_overtime(): void
    {
        $policy = $this->policy([
            'break_policy' => 'none',
            'overtime_enabled' => true,
            'daily_regular_minutes' => 480,
        ]);

        $result = $this->calculator->calculate(
            $policy,
            CarbonImmutable::parse('2026-01-05 01:00:00', 'UTC'),
            CarbonImmutable::parse('2026-01-05 09:00:00', 'UTC'),
        );

        $this->assertSame(480, $result['regular_minutes']);
        $this->assertSame(0, $result['overtime_minutes']);
    }

    public function test_time_out_not_after_time_in_produces_zero_minutes(): void
    {
        $timeIn = CarbonImmutable::parse('2026-01-05 01:00:00', 'UTC');

        $result = $this->calculator->calculate($this->policy(), $timeIn, $timeIn->subHour());

        $this->assertSame(0, $result['gross_minutes']);
        $this->assertSame(0, $result['break_minutes']);
        $this->assertSame(0, $result['rendered_minutes']);
    }

    public function test_is_late_returns_false_without_shift_start(): void
    {
        $policy = $this->policy(['shift_start' => null, 'shift_end' => null]);

        $this->assertFalse($this->calculator->isLate(
            $policy,
            CarbonImmutable::parse('2026-01-05 05:00:00', 'UTC'),
            '2026-01-05',
        ));
    }

    public function test_is_late_compares_local_time_against_shift_start_and_grace(): void
    {
        $policy = $this->policy(['shift_start' => '09:00:00', 'shift_end' => '17:00:00', 'grace_minutes' => 15]);

        // 09:15:00 Asia/Manila == 01:15:00 UTC — exactly at the grace boundary, not late.
        $this->assertFalse($this->calculator->isLate(
            $policy,
            CarbonImmutable::parse('2026-01-05 01:15:00', 'UTC'),
            '2026-01-05',
        ));

        // One second past the grace period is late.
        $this->assertTrue($this->calculator->isLate(
            $policy,
            CarbonImmutable::parse('2026-01-05 01:15:01', 'UTC'),
            '2026-01-05',
        ));

        // Before shift start is not late.
        $this->assertFalse($this->calculator->isLate(
            $policy,
            CarbonImmutable::parse('2026-01-05 00:45:00', 'UTC'),
            '2026-01-05',
        ));
    }

    public function test_is_late_with_zero_grace_flags_any_second_after_shift_start(): void
    {
        $policy = $this->policy(['shift_start' => '08:30', 'shift_end' => '17:30', 'grace_minutes' => 0]);

        $this->assertFalse($this->calculator->isLate(
            $policy,
            CarbonImmutable::parse('2026-01-05 00:30:00', 'UTC'),
            '2026-01-05',
        ));

        $this->assertTrue($this->calculator->isLate(
            $policy,
            CarbonImmutable::parse('2026-01-05 00:30:01', 'UTC'),
            '2026-01-05',
        ));
    }

    public function test_is_late_respects_policy_timezone_not_utc(): void
    {
        $policy = $this->policy([
            'timezone' => 'America/New_York',
            'shift_start' => '09:00',
            'shift_end' => '17:00',
            'grace_minutes' => 0,
        ]);

        // 14:00 UTC == 09:00 EST (January) in New York.
        $this->assertFalse($this->calculator->isLate(
            $policy,
            CarbonImmutable::parse('2026-01-05 14:00:00', 'UTC'),
            '2026-01-05',
        ));

        // 14:00 UTC would be 22:00 in Manila, which would be late — proves policy timezone is used.
        $this->assertTrue($this->calculator->isLate(
            $policy,
            CarbonImmutable::parse('2026-01-05 14:01:00', 'UTC'),
            '2026-01-05',
        ));
    }

    public function test_local_date_crosses_midnight_in_policy_timezone(): void
    {
        $manila = $this->policy(['timezone' => 'Asia/Manila']);

        $this->assertSame('2026-01-05', $this->calculator->localDate(
            $manila,
            CarbonImmutable::parse('2026-01-05 15:59:59', 'UTC'),
        ));
        $this->assertSame('2026-01-06', $this->calculator->localDate(
            $manila,
            CarbonImmutable::parse('2026-01-05 16:00:00', 'UTC'),
        ));

        $losAngeles = $this->policy(['timezone' => 'America/Los_Angeles']);

        // 03:00 UTC on Jan 6 is still 19:00 PST on Jan 5.
        $this->assertSame('2026-01-05', $this->calculator->localDate(
            $losAngeles,
            CarbonImmutable::parse('2026-01-06 03:00:00', 'UTC'),
        ));
    }

    public function test_invalid_timezone_falls_back_to_utc_safely(): void
    {
        $policy = $this->policy(['timezone' => 'Not/A_Zone']);

        $this->assertSame('UTC', $this->calculator->timezone($policy)->getName());
        $this->assertSame('2026-01-05', $this->calculator->localDate(
            $policy,
            CarbonImmutable::parse('2026-01-05 23:30:00', 'UTC'),
        ));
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
            'shift_start' => null,
            'shift_end' => null,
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
        $policy->version = 1;

        return $policy;
    }
}

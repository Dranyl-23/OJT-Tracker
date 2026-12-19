<?php

namespace Tests\Unit;

use App\Models\OjtPolicy;
use App\Services\DutyHoursCalculatorService;
use Carbon\CarbonImmutable;
use PHPUnit\Framework\TestCase;

class OjtAnalyticsServiceTest extends TestCase
{
    public function test_scheduled_daily_minutes_and_late_minutes_compute_integer_minutes(): void
    {
        $calculator = new DutyHoursCalculatorService;

        $policy = new OjtPolicy([
            'timezone' => 'Asia/Manila',
            'shift_start' => '08:00',
            'shift_end' => '17:00',
            'grace_minutes' => 10,
            'break_policy' => 'fixed',
            'fixed_break_minutes' => 60,
            'breaks_deductible' => true,
        ]);

        $this->assertSame(480, $calculator->scheduledDailyMinutes($policy));

        // 08:09 Manila = 00:09 UTC (inside 10m grace)
        $onTime = CarbonImmutable::parse('2026-01-05 00:09:00', 'UTC');
        $this->assertFalse($calculator->isLate($policy, $onTime, '2026-01-05'));
        $this->assertSame(0, $calculator->lateMinutes($policy, $onTime, '2026-01-05'));

        // 08:27 Manila = 00:27 UTC (late; 27 minutes past shift_start)
        $late = CarbonImmutable::parse('2026-01-05 00:27:00', 'UTC');
        $this->assertTrue($calculator->isLate($policy, $late, '2026-01-05'));
        $this->assertSame(27, $calculator->lateMinutes($policy, $late, '2026-01-05'));
    }
}

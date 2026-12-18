<?php

namespace App\Services;

use App\Models\AttendanceBreak;
use App\Models\OjtPolicy;
use Carbon\CarbonImmutable;
use Carbon\CarbonInterface;
use DateTimeZone;

/**
 * Authoritative duty-hours arithmetic. All durations are exact integer minutes.
 */
class DutyHoursCalculatorService
{
    /**
     * @param  iterable<int, AttendanceBreak|array{start: CarbonInterface|string, end: CarbonInterface|string}>  $breaks
     * @return array{
     *     gross_minutes: int,
     *     break_minutes: int,
     *     net_minutes: int,
     *     rendered_minutes: int,
     *     regular_minutes: int,
     *     overtime_minutes: int,
     * }
     */
    public function calculate(OjtPolicy $policy, CarbonInterface $timeIn, CarbonInterface $timeOut, iterable $breaks = []): array
    {
        $in = CarbonImmutable::instance($timeIn)->utc();
        $out = CarbonImmutable::instance($timeOut)->utc();

        $grossSeconds = $out->getTimestamp() - $in->getTimestamp();
        $gross = max(0, intdiv(max(0, $grossSeconds), 60));

        $breakMinutes = $this->deductibleBreakMinutes($policy, $gross, $breaks);

        $net = max(0, $gross - $breakMinutes);
        $rendered = $this->applyRounding($net, $policy->rounding_mode, max(1, (int) $policy->rounding_increment_minutes));

        if ($policy->overtime_enabled) {
            $threshold = max(1, (int) $policy->daily_regular_minutes);
            $overtime = max(0, $rendered - $threshold);
            $regular = $rendered - $overtime;
        } else {
            $regular = $rendered;
            $overtime = 0;
        }

        return [
            'gross_minutes' => $gross,
            'break_minutes' => $breakMinutes,
            'net_minutes' => $net,
            'rendered_minutes' => $rendered,
            'regular_minutes' => $regular,
            'overtime_minutes' => $overtime,
        ];
    }

    /**
     * Whether the time-in falls outside the shift start plus the configured grace period.
     */
    public function isLate(OjtPolicy $policy, CarbonInterface $timeIn, string $attendanceDate): bool
    {
        if (! $policy->shift_start) {
            return false;
        }

        $timezone = $this->timezone($policy);
        $localIn = CarbonImmutable::instance($timeIn)->utc()->setTimezone($timezone);

        $shiftStart = CarbonImmutable::createFromFormat(
            'Y-m-d H:i:s',
            $attendanceDate.' '.$this->normalizeTime($policy->shift_start),
            $timezone,
        );

        if ($shiftStart === false) {
            return false;
        }

        return $localIn->greaterThan($shiftStart->addMinutes((int) $policy->grace_minutes));
    }

    public function localDate(OjtPolicy $policy, CarbonInterface $instant): string
    {
        return CarbonImmutable::instance($instant)->utc()->setTimezone($this->timezone($policy))->toDateString();
    }

    public function timezone(OjtPolicy $policy): DateTimeZone
    {
        try {
            return new DateTimeZone($policy->timezone ?: 'UTC');
        } catch (\Exception) {
            return new DateTimeZone('UTC');
        }
    }

    public function normalizeTime(?string $time): string
    {
        if ($time === null || $time === '') {
            return '00:00:00';
        }

        return strlen($time) === 5 ? $time.':00' : $time;
    }

    /**
     * @param  iterable<int, AttendanceBreak|array{start: CarbonInterface|string, end: CarbonInterface|string}>  $breaks
     */
    private function deductibleBreakMinutes(OjtPolicy $policy, int $gross, iterable $breaks): int
    {
        if (! $policy->breaks_deductible) {
            return 0;
        }

        return match ($policy->break_policy) {
            'fixed' => min((int) $policy->fixed_break_minutes, $gross),
            'manual' => $this->manualBreakMinutes($breaks),
            default => 0,
        };
    }

    /**
     * @param  iterable<int, AttendanceBreak|array{start: CarbonInterface|string, end: CarbonInterface|string}>  $breaks
     */
    private function manualBreakMinutes(iterable $breaks): int
    {
        $total = 0;

        foreach ($breaks as $break) {
            $start = $break instanceof AttendanceBreak ? $break->break_start_at : $break['start'];
            $end = $break instanceof AttendanceBreak ? $break->break_end_at : $break['end'];

            if ($start === null || $end === null) {
                continue;
            }

            $startAt = CarbonImmutable::parse($start)->utc();
            $endAt = CarbonImmutable::parse($end)->utc();
            $seconds = $endAt->getTimestamp() - $startAt->getTimestamp();

            if ($seconds > 0) {
                $total += intdiv($seconds, 60);
            }
        }

        return $total;
    }

    private function applyRounding(int $minutes, string $mode, int $increment): int
    {
        return match ($mode) {
            'floor' => intdiv($minutes, $increment) * $increment,
            'nearest' => (int) (round($minutes / $increment) * $increment),
            'ceiling' => (int) (ceil($minutes / $increment) * $increment),
            default => $minutes,
        };
    }
}

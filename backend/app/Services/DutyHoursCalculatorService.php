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
        $shiftStart = $this->shiftStartInstant($policy, $attendanceDate);
        if ($shiftStart === null) {
            return false;
        }

        $localIn = CarbonImmutable::instance($timeIn)->utc()->setTimezone($this->timezone($policy));

        return $localIn->greaterThan($shiftStart->addMinutes((int) $policy->grace_minutes));
    }

    /**
     * Whole minutes clocked in after scheduled shift_start when arriving past the grace period.
     */
    public function lateMinutes(OjtPolicy $policy, CarbonInterface $timeIn, string $attendanceDate): int
    {
        if (! $this->isLate($policy, $timeIn, $attendanceDate)) {
            return 0;
        }

        return $this->minutesPastShiftStart($policy, $timeIn, $attendanceDate);
    }

    /**
     * Whole minutes clocked in past shift_start without re-checking grace_minutes.
     */
    public function minutesPastShiftStart(OjtPolicy $policy, CarbonInterface $timeIn, string $attendanceDate): int
    {
        $shiftStart = $this->shiftStartInstant($policy, $attendanceDate);
        if ($shiftStart === null) {
            return 0;
        }

        $localIn = CarbonImmutable::instance($timeIn)->utc()->setTimezone($this->timezone($policy));

        return max(0, intdiv($localIn->getTimestamp() - $shiftStart->getTimestamp(), 60));
    }

    /**
     * Scheduled countable minutes for one workday (shift length minus fixed deductible break).
     */
    public function scheduledDailyMinutes(OjtPolicy $policy): int
    {
        if (! $policy->shift_start || ! $policy->shift_end) {
            return 0;
        }

        $startMinutes = $this->toMinutesFromMidnight($policy->shift_start);
        $endMinutes = $this->toMinutesFromMidnight($policy->shift_end);
        $shiftMinutes = $endMinutes <= $startMinutes
            ? (1440 - $startMinutes) + $endMinutes
            : $endMinutes - $startMinutes;

        $deduction = 0;
        if ($policy->break_policy === 'fixed' && $policy->breaks_deductible) {
            $deduction = min((int) $policy->fixed_break_minutes, $shiftMinutes);
        }

        return max(0, $shiftMinutes - $deduction);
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

    private function shiftStartInstant(OjtPolicy $policy, string $attendanceDate): ?CarbonImmutable
    {
        if (! $policy->shift_start) {
            return null;
        }

        $timezone = $this->timezone($policy);
        $shiftStart = CarbonImmutable::createFromFormat(
            'Y-m-d H:i:s',
            $attendanceDate.' '.$this->normalizeTime($policy->shift_start),
            $timezone,
        );

        return $shiftStart === false ? null : $shiftStart;
    }

    private function toMinutesFromMidnight(string $time): int
    {
        [$hours, $minutes] = array_pad(array_map('intval', explode(':', $time)), 2, 0);

        return ($hours * 60) + $minutes;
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

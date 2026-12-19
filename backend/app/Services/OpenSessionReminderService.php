<?php

namespace App\Services;

use App\Models\AttendanceRecord;
use App\Models\OjtPolicy;
use App\Notifications\QueuedOpenSessionReminder;
use Carbon\CarbonImmutable;

class OpenSessionReminderService
{
    public function __construct(
        private readonly DutyHoursCalculatorService $calculator,
        private readonly AuditLogService $audit,
    ) {}

    /**
     * Compute the UTC instant when an open session becomes overdue for a reminder,
     * or null when shift_end is unconfigured.
     */
    public function dueAtUtc(AttendanceRecord $record, int $delayMinutes): ?CarbonImmutable
    {
        /** @var OjtPolicy|null $policy */
        $policy = $record->policy;
        if (! $policy || ! $policy->shift_end) {
            return null;
        }

        $timezone = $this->calculator->timezone($policy);
        $date = $record->attendance_date?->format('Y-m-d');
        if (! $date) {
            return null;
        }

        $shiftEndLocal = CarbonImmutable::createFromFormat(
            'Y-m-d H:i:s',
            $date.' '.$this->calculator->normalizeTime($policy->shift_end),
            $timezone,
        );

        if ($shiftEndLocal === false) {
            return null;
        }

        if ($policy->shift_start) {
            $startNorm = $this->calculator->normalizeTime($policy->shift_start);
            $endNorm = $this->calculator->normalizeTime($policy->shift_end);
            if ($endNorm <= $startNorm) {
                $shiftEndLocal = $shiftEndLocal->addDay();
            }
        }

        $shiftEndUtc = $shiftEndLocal->utc();
        $timeInUtc = CarbonImmutable::instance($record->time_in_at)->utc();
        $anchor = $shiftEndUtc->greaterThan($timeInUtc) ? $shiftEndUtc : $timeInUtc;

        return $anchor->addMinutes(max(5, $delayMinutes));
    }

    /**
     * Compute the scheduled local shift end instant for display in emails/API.
     */
    public function scheduledShiftEndLocal(AttendanceRecord $record): ?CarbonImmutable
    {
        /** @var OjtPolicy|null $policy */
        $policy = $record->policy;
        $date = $record->attendance_date?->format('Y-m-d');

        if (! $policy || ! $policy->shift_end || ! $date) {
            return null;
        }

        $timezone = $this->calculator->timezone($policy);
        $shiftEndLocal = CarbonImmutable::createFromFormat(
            'Y-m-d H:i:s',
            $date.' '.$this->calculator->normalizeTime($policy->shift_end),
            $timezone,
        );

        if ($shiftEndLocal === false) {
            return null;
        }

        if ($policy->shift_start) {
            $startNorm = $this->calculator->normalizeTime($policy->shift_start);
            $endNorm = $this->calculator->normalizeTime($policy->shift_end);
            if ($endNorm <= $startNorm) {
                $shiftEndLocal = $shiftEndLocal->addDay();
            }
        }

        return $shiftEndLocal;
    }

    public function sendDueReminders(): int
    {
        $nowUtc = CarbonImmutable::now('UTC');
        $sent = 0;

        $records = AttendanceRecord::query()
            ->where('status', AttendanceRecord::STATUS_OPEN)
            ->whereNull('reminder_sent_at')
            ->with(['user', 'policy'])
            ->get();

        $frontend = rtrim((string) config('app.frontend_url'), '/');
        $attendanceUrl = $frontend.'/attendance';

        foreach ($records as $record) {
            $user = $record->user;
            if (! $user || ! $user->open_session_reminder_enabled) {
                continue;
            }

            $delayMinutes = max(5, (int) ($user->open_session_reminder_minutes ?? 30));
            $dueAt = $this->dueAtUtc($record, $delayMinutes);
            if (! $dueAt || $nowUtc->lessThan($dueAt)) {
                continue;
            }

            // Guard against overlapping workers with a conditional timestamp update before queuing.
            $claimed = AttendanceRecord::query()
                ->whereKey($record->id)
                ->where('status', AttendanceRecord::STATUS_OPEN)
                ->whereNull('reminder_sent_at')
                ->update(['reminder_sent_at' => $nowUtc]);

            if ($claimed !== 1) {
                continue;
            }

            $timezone = $this->calculator->timezone($record->policy);
            $timeInLocal = CarbonImmutable::instance($record->time_in_at)
                ->setTimezone($timezone)
                ->format('M j, g:i A (T)');
            $shiftEnd = $this->scheduledShiftEndLocal($record);
            $shiftEndLocal = $shiftEnd ? $shiftEnd->format('M j, g:i A (T)') : 'scheduled shift end';

            $user->notify(new QueuedOpenSessionReminder($timeInLocal, $shiftEndLocal, $attendanceUrl));
            $this->audit->log($user, 'attendance.reminder_sent', $record, null, [
                'attendance_date' => $record->attendance_date?->format('Y-m-d'),
                'delay_minutes' => $delayMinutes,
            ]);

            $sent++;
        }

        return $sent;
    }
}

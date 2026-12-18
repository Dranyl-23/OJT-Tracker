<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\AttendanceRecord;
use Carbon\CarbonImmutable;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class CalendarController extends Controller
{
    public function index(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'month' => ['nullable', 'string', 'regex:/^\d{4}-(0[1-9]|1[0-2])$/'],
        ]);

        $month = $validated['month'] ?? CarbonImmutable::now('UTC')->format('Y-m');
        $start = CarbonImmutable::createFromFormat('Y-m-d', $month.'-01')->startOfDay();
        $end = $start->endOfMonth();

        $records = AttendanceRecord::query()
            ->where('user_id', $request->user()->id)
            ->whereBetween('attendance_date', [$start->toDateString(), $end->toDateString()])
            ->orderBy('time_in_at')
            ->get();

        $days = [];

        foreach ($records as $record) {
            $date = $record->attendance_date->format('Y-m-d');
            $days[$date] ??= ['date' => $date, 'rendered_minutes' => 0, 'sessions' => 0, 'records' => []];
            $days[$date]['sessions']++;

            if ($record->status === AttendanceRecord::STATUS_COMPLETED) {
                $days[$date]['rendered_minutes'] += (int) $record->rendered_minutes;
            }

            $days[$date]['records'][] = [
                'id' => $record->id,
                'status' => $record->status,
                'time_in_at' => $record->time_in_at->toIso8601ZuluString(),
                'time_out_at' => $record->time_out_at?->toIso8601ZuluString(),
                'rendered_minutes' => $record->rendered_minutes,
                'is_late' => (bool) $record->is_late,
                'is_self_corrected' => (bool) $record->is_self_corrected,
                'verification_status' => $record->verification_status,
            ];
        }

        ksort($days);

        return response()->json([
            'data' => [
                'month' => $month,
                'days' => (object) $days,
            ],
        ]);
    }
}

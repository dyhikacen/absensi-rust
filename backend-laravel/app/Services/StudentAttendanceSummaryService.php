<?php

namespace App\Services;

use App\Models\Attendance;
use App\Models\AttendanceSetting;
use App\Models\Student;
use Carbon\Carbon;
use Illuminate\Support\Collection;
use Throwable;

class StudentAttendanceSummaryService
{
    private const DAY_NAMES = [
        0 => 'Minggu',
        1 => 'Senin',
        2 => 'Selasa',
        3 => 'Rabu',
        4 => 'Kamis',
        5 => 'Jumat',
        6 => 'Sabtu',
    ];

    private const SOURCE_LABELS = [
        'rust_scan' => 'Scan QR Real-time',
        'rust_offline_sync' => 'Batch Offline',
        'pondok_web' => 'Izin/Sakit Pondok',
        'cron_auto_alpa' => 'Auto-Alpa',
    ];

    private const STATUS_LABELS = [
        'hadir' => 'Hadir',
        'telat' => 'Terlambat',
        'izin' => 'Izin',
        'sakit' => 'Sakit',
        'alpa' => 'Alpa',
    ];

    /**
     * Build attendance summary statistics and descending daily history rows for a student within a date range.
     *
     * @return array{
     *     late_threshold: string,
     *     late_threshold_short: string,
     *     stats: array{
     *         total_recorded: int,
     *         attendance_rate: float,
     *         hadir: int,
     *         telat: int,
     *         late_minutes: int,
     *         izin: int,
     *         sakit: int,
     *         izin_sakit: int,
     *         alpa: int
     *     },
     *     history_rows: Collection<int, array<string, mixed>>
     * }
     */
    public function buildReport(Student $student, string $startDate, string $endDate): array
    {
        $attendances = Attendance::query()
            ->with('verifier:id,name')
            ->where('student_id', $student->id)
            ->whereBetween('attendance_date', [$startDate, $endDate])
            ->orderByDesc('attendance_date')
            ->get();

        $lateThreshold = $this->resolveLateThreshold();
        $thresholdTime = $this->parseTime($lateThreshold);

        $hadirCount = 0;
        $telatCount = 0;
        $izinCount = 0;
        $sakitCount = 0;
        $alpaCount = 0;
        $totalLateMinutes = 0;

        $historyRows = $attendances->map(function (Attendance $row) use (
            &$hadirCount,
            &$telatCount,
            &$izinCount,
            &$sakitCount,
            &$alpaCount,
            &$totalLateMinutes,
            $thresholdTime
        ): array {
            $lateMinutes = null;

            switch ($row->status) {
                case 'hadir':
                    $hadirCount++;
                    break;
                case 'telat':
                    $telatCount++;
                    $computedLate = $this->computeLateMinutes($row->check_in_time, $thresholdTime);
                    if ($computedLate > 0) {
                        $lateMinutes = $computedLate;
                        $totalLateMinutes += $computedLate;
                    }
                    break;
                case 'izin':
                    $izinCount++;
                    break;
                case 'sakit':
                    $sakitCount++;
                    break;
                case 'alpa':
                    $alpaCount++;
                    break;
            }

            return [
                'attendance_date' => $row->attendance_date->format('Y-m-d'),
                'day_name' => self::DAY_NAMES[$row->attendance_date->dayOfWeek] ?? '-',
                'check_in_time' => $row->check_in_time,
                'late_minutes' => $lateMinutes,
                'status' => $row->status,
                'status_label' => self::STATUS_LABELS[$row->status] ?? ucfirst($row->status),
                'source_label' => self::SOURCE_LABELS[$row->source] ?? $row->source,
                'verifier_name' => $row->verifier?->name,
                'notes' => $row->notes,
            ];
        });

        $totalRecorded = $attendances->count();
        $attendanceRate = $totalRecorded > 0
            ? round((($hadirCount + $telatCount) / $totalRecorded) * 100, 1)
            : 0.0;

        return [
            'late_threshold' => $lateThreshold,
            'late_threshold_short' => substr($lateThreshold, 0, 5),
            'stats' => [
                'total_recorded' => $totalRecorded,
                'attendance_rate' => $attendanceRate,
                'hadir' => $hadirCount,
                'telat' => $telatCount,
                'late_minutes' => $totalLateMinutes,
                'izin' => $izinCount,
                'sakit' => $sakitCount,
                'izin_sakit' => $izinCount + $sakitCount,
                'alpa' => $alpaCount,
            ],
            'history_rows' => $historyRows,
        ];
    }

    /**
     * Fetch today's attendance snapshot for a student (or "Belum Scan" when no record exists yet).
     *
     * @return array{date: string, status: string, scan_time: ?string, late_minutes: int, notes: ?string}
     */
    public function todaySnapshot(Student $student, ?string $targetDate = null, ?string $lateThreshold = null): array
    {
        $date = $targetDate ?? now()->toDateString();
        $threshold = $lateThreshold ?? $this->resolveLateThreshold();

        $todayRecord = Attendance::query()
            ->where('student_id', $student->id)
            ->whereDate('attendance_date', $date)
            ->first();

        if ($todayRecord === null) {
            return [
                'date' => $date,
                'status' => 'Belum Scan',
                'scan_time' => null,
                'late_minutes' => 0,
                'notes' => null,
            ];
        }

        $lateMinutes = 0;
        if ($todayRecord->status === 'telat') {
            $lateMinutes = $this->computeLateMinutes($todayRecord->check_in_time, $this->parseTime($threshold));
        }

        return [
            'date' => $date,
            'status' => self::STATUS_LABELS[$todayRecord->status] ?? ucfirst($todayRecord->status),
            'scan_time' => $todayRecord->check_in_time,
            'late_minutes' => $lateMinutes,
            'notes' => $todayRecord->notes,
        ];
    }

    private function resolveLateThreshold(): string
    {
        return AttendanceSetting::query()->orderBy('id')->value('late_threshold_time') ?? '07:00:00';
    }

    private function parseTime(string $rawTime): Carbon|false
    {
        $trimmed = trim($rawTime);
        $normalized = strlen($trimmed) === 5 ? $trimmed.':00' : substr($trimmed, 0, 8);

        try {
            return Carbon::createFromFormat('H:i:s', $normalized);
        } catch (Throwable) {
            return false;
        }
    }

    private function computeLateMinutes(?string $checkInTime, Carbon|false $thresholdTime): int
    {
        if ($checkInTime === null || $thresholdTime === false) {
            return 0;
        }

        $checkIn = $this->parseTime($checkInTime);
        if ($checkIn === false || ! $checkIn->greaterThan($thresholdTime)) {
            return 0;
        }

        return (int) $thresholdTime->diffInMinutes($checkIn);
    }
}

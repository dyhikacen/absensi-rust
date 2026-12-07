<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Attendance;
use App\Models\AttendanceSetting;
use App\Models\Student;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Illuminate\View\View;

class DashboardController extends Controller
{
    public function index(Request $request): View
    {
        $today = now()->toDateString();
        $startDate = $request->input('start_date', now()->subDays(29)->toDateString());
        $endDate = $request->input('end_date', $today);

        if ($startDate > $endDate) {
            [$startDate, $endDate] = [$endDate, $startDate];
        }

        $todayCounts = Attendance::query()
            ->where('attendance_date', $today)
            ->selectRaw('status, COUNT(*) as total')
            ->groupBy('status')
            ->pluck('total', 'status');

        $summary = [
            'hadir' => (int) ($todayCounts['hadir'] ?? 0),
            'telat' => (int) ($todayCounts['telat'] ?? 0),
            'izin_sakit' => (int) (($todayCounts['izin'] ?? 0) + ($todayCounts['sakit'] ?? 0)),
            'alpa' => (int) ($todayCounts['alpa'] ?? 0),
            'total_active_students' => Student::query()->where('is_active', true)->count(),
        ];

        $setting = AttendanceSetting::query()->orderBy('id')->first();

        $topLateStudents = $this->topStudentsByStatus('telat', $startDate, $endDate);
        $topAlpaStudents = $this->topStudentsByStatus('alpa', $startDate, $endDate);

        return view('admin.dashboard', [
            'today' => $today,
            'startDate' => $startDate,
            'endDate' => $endDate,
            'summary' => $summary,
            'setting' => $setting,
            'topLateStudents' => $topLateStudents,
            'topAlpaStudents' => $topAlpaStudents,
            'lateChartLabels' => $topLateStudents->map(fn (array $row): string => $row['name'])->values(),
            'lateChartCounts' => $topLateStudents->map(fn (array $row): int => $row['total'])->values(),
            'alpaChartLabels' => $topAlpaStudents->map(fn (array $row): string => $row['name'])->values(),
            'alpaChartCounts' => $topAlpaStudents->map(fn (array $row): int => $row['total'])->values(),
        ]);
    }

    /**
     * Aggregate top 10 active students for a specific attendance status within a date range.
     *
     * @return Collection<int, array{student_id: int, nis: string, name: string, class_name: string, student_type: string, total: int}>
     */
    private function topStudentsByStatus(string $status, string $startDate, string $endDate): Collection
    {
        return Attendance::query()
            ->select('student_id')
            ->selectRaw('COUNT(*) as total_count')
            ->where('status', $status)
            ->whereBetween('attendance_date', [$startDate, $endDate])
            ->whereHas('student', static fn ($q) => $q->where('is_active', true))
            ->groupBy('student_id')
            ->orderByDesc('total_count')
            ->limit(10)
            ->with('student.schoolClass:id,name')
            ->get()
            ->map(static function (Attendance $row): array {
                return [
                    'student_id' => $row->student_id,
                    'nis' => $row->student?->nis ?? '-',
                    'name' => $row->student?->full_name ?? 'Tidak diketahui',
                    'class_name' => $row->student?->schoolClass?->name ?? '-',
                    'student_type' => $row->student?->student_type ?? 'reguler',
                    'total' => (int) $row->total_count,
                ];
            });
    }
}

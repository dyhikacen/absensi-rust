<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Http\Requests\Web\StoreStudentRequest;
use App\Http\Requests\Web\ToggleSuspensionRequest;
use App\Http\Requests\Web\UpdateStudentRequest;
use App\Models\Attendance;
use App\Models\AttendanceSetting;
use App\Models\SchoolClass;
use App\Models\Student;
use Carbon\Carbon;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;
use Throwable;

class StudentController extends Controller
{
    public function index(Request $request): View
    {
        $classes = SchoolClass::query()->orderBy('grade_level')->orderBy('name')->get();

        $students = $this->filteredStudentsQuery($request)
            ->orderBy('full_name')
            ->paginate(20)
            ->withQueryString();

        return view('admin.students.index', [
            'students' => $students,
            'classes' => $classes,
            'filters' => $request->only(['q', 'class_id', 'student_type', 'suspended']),
        ]);
    }

    public function create(): View
    {
        $classes = SchoolClass::query()->orderBy('grade_level')->orderBy('name')->get();

        return view('admin.students.form', [
            'student' => null,
            'classes' => $classes,
        ]);
    }

    public function store(StoreStudentRequest $request): RedirectResponse
    {
        $validated = $request->validated();
        $validated['is_active'] = (bool) ($validated['is_active'] ?? true);

        $student = Student::query()->create($validated);

        return redirect()
            ->route('admin.students.index')
            ->with('status', "Siswa {$student->full_name} berhasil ditambahkan dengan QR Token otomatis.");
    }

    public function edit(Student $student): View
    {
        $classes = SchoolClass::query()->orderBy('grade_level')->orderBy('name')->get();

        return view('admin.students.form', [
            'student' => $student,
            'classes' => $classes,
        ]);
    }

    public function update(UpdateStudentRequest $request, Student $student): RedirectResponse
    {
        $validated = $request->validated();
        $validated['is_active'] = (bool) ($validated['is_active'] ?? false);

        $student->update($validated);

        return redirect()
            ->route('admin.students.index')
            ->with('status', "Data siswa {$student->full_name} berhasil diperbarui.");
    }

    public function destroy(Student $student): RedirectResponse
    {
        $name = $student->full_name;
        $student->delete();

        return redirect()
            ->route('admin.students.index')
            ->with('status', "Data siswa {$name} berhasil dihapus.");
    }

    public function toggleSuspension(ToggleSuspensionRequest $request, Student $student): RedirectResponse
    {
        $validated = $request->validated();
        $isSuspended = (bool) $validated['is_suspended'];

        $student->update([
            'is_suspended' => $isSuspended,
            'suspension_reason' => $isSuspended ? ($validated['suspension_reason'] ?? null) : null,
        ]);

        $statusMessage = $isSuspended
            ? "Siswa {$student->full_name} ditandai SKORSING."
            : "Status skorsing {$student->full_name} dicabut (diizinkan masuk).";

        return redirect()
            ->route('admin.students.index')
            ->with('status', $statusMessage);
    }

    public function resetQr(Student $student): RedirectResponse
    {
        $student->regenerateQrToken();

        return redirect()
            ->route('admin.students.index')
            ->with('status', "QR Token baru untuk {$student->full_name} berhasil dibuat.");
    }

    public function card(Student $student): View
    {
        $student->load('schoolClass');

        return view('admin.students.card', [
            'student' => $student,
        ]);
    }

    public function stats(Request $request, Student $student): View
    {
        $student->load('schoolClass:id,name');

        $period = $this->resolveStatsPeriod($request);

        $attendances = Attendance::query()
            ->with('verifier:id,name')
            ->where('student_id', $student->id)
            ->whereBetween('attendance_date', [$period['start_date'], $period['end_date']])
            ->orderByDesc('attendance_date')
            ->get();

        $lateThreshold = AttendanceSetting::query()->orderBy('id')->value('late_threshold_time') ?? '07:00:00';

        $hadirCount = 0;
        $telatCount = 0;
        $izinCount = 0;
        $sakitCount = 0;
        $alpaCount = 0;
        $totalLateMinutes = 0;

        $thresholdTime = Carbon::createFromFormat('H:i:s', strlen($lateThreshold) === 5 ? $lateThreshold.':00' : $lateThreshold);
        $dayNames = [
            0 => 'Minggu',
            1 => 'Senin',
            2 => 'Selasa',
            3 => 'Rabu',
            4 => 'Kamis',
            5 => 'Jumat',
            6 => 'Sabtu',
        ];
        $sourceLabels = [
            'rust_scan' => 'Scan QR Real-time',
            'rust_offline_sync' => 'Batch Offline',
            'pondok_web' => 'Izin/Sakit Pondok',
            'cron_auto_alpa' => 'Auto-Alpa',
        ];

        $historyRows = $attendances->map(static function (Attendance $row) use (
            &$hadirCount,
            &$telatCount,
            &$izinCount,
            &$sakitCount,
            &$alpaCount,
            &$totalLateMinutes,
            $thresholdTime,
            $dayNames,
            $sourceLabels
        ): array {
            $lateMinutes = null;

            switch ($row->status) {
                case 'hadir':
                    $hadirCount++;
                    break;
                case 'telat':
                    $telatCount++;
                    if ($row->check_in_time !== null && $thresholdTime !== false) {
                        $normalizedCheckIn = strlen($row->check_in_time) === 5
                            ? $row->check_in_time.':00'
                            : $row->check_in_time;
                        $checkIn = Carbon::createFromFormat('H:i:s', $normalizedCheckIn);
                        if ($checkIn !== false && $checkIn->greaterThan($thresholdTime)) {
                            $lateMinutes = (int) $thresholdTime->diffInMinutes($checkIn);
                            $totalLateMinutes += $lateMinutes;
                        }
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
                'day_name' => $dayNames[$row->attendance_date->dayOfWeek] ?? '-',
                'check_in_time' => $row->check_in_time,
                'late_minutes' => $lateMinutes,
                'status' => $row->status,
                'source_label' => $sourceLabels[$row->source] ?? $row->source,
                'verifier_name' => $row->verifier?->name,
                'notes' => $row->notes,
            ];
        });

        $totalRecorded = $attendances->count();
        $attendanceRate = $totalRecorded > 0
            ? round((($hadirCount + $telatCount) / $totalRecorded) * 100, 1)
            : 0.0;

        $allStudents = Student::query()
            ->with('schoolClass:id,name')
            ->orderBy('full_name')
            ->get(['id', 'class_id', 'nis', 'full_name', 'student_type', 'is_active']);

        return view('admin.students.stats', [
            'student' => $student,
            'allStudents' => $allStudents,
            'period' => $period,
            'lateThresholdShort' => substr($lateThreshold, 0, 5),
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
            'historyRows' => $historyRows,
            'monthNames' => [
                1 => 'Januari',
                2 => 'Februari',
                3 => 'Maret',
                4 => 'April',
                5 => 'Mei',
                6 => 'Juni',
                7 => 'Juli',
                8 => 'Agustus',
                9 => 'September',
                10 => 'Oktober',
                11 => 'November',
                12 => 'Desember',
            ],
            'years' => range(max(2024, (int) now()->year - 2), (int) now()->year + 1),
        ]);
    }

    /**
     * Resolve stats date window from month/year or custom date range parameters.
     *
     * @return array{mode: string, month: int, year: int, start_date: string, end_date: string, query: array<string, mixed>}
     */
    private function resolveStatsPeriod(Request $request): array
    {
        $now = now();
        $mode = (string) $request->input('mode', 'month');
        $month = max(1, min(12, (int) $request->input('month', $now->month)));
        $year = max(2020, min($now->year + 2, (int) $request->input('year', $now->year)));

        if ($mode === 'range' && ($request->filled('start_date') || $request->filled('end_date'))) {
            $startDate = $this->parseDateOrFallback((string) $request->input('start_date', ''), $now->copy()->startOfMonth()->toDateString());
            $endDate = $this->parseDateOrFallback((string) $request->input('end_date', ''), $now->copy()->endOfMonth()->toDateString());
            if ($startDate > $endDate) {
                [$startDate, $endDate] = [$endDate, $startDate];
            }

            return [
                'mode' => 'range',
                'month' => $month,
                'year' => $year,
                'start_date' => $startDate,
                'end_date' => $endDate,
                'query' => [
                    'mode' => 'range',
                    'start_date' => $startDate,
                    'end_date' => $endDate,
                ],
            ];
        }

        $baseMonth = Carbon::createFromDate($year, $month, 1);

        return [
            'mode' => 'month',
            'month' => $month,
            'year' => $year,
            'start_date' => $baseMonth->copy()->startOfMonth()->toDateString(),
            'end_date' => $baseMonth->copy()->endOfMonth()->toDateString(),
            'query' => [
                'mode' => 'month',
                'month' => $month,
                'year' => $year,
            ],
        ];
    }

    private function parseDateOrFallback(string $rawDate, string $fallback): string
    {
        $trimmed = trim($rawDate);
        if ($trimmed === '') {
            return $fallback;
        }

        try {
            return Carbon::createFromFormat('Y-m-d', $trimmed)->toDateString();
        } catch (Throwable) {
            return $fallback;
        }
    }

    public function printCards(Request $request): View
    {
        $classes = SchoolClass::query()->orderBy('grade_level')->orderBy('name')->get();

        $students = $this->filteredStudentsQuery($request)
            ->where('is_active', true)
            ->orderBy('class_id')
            ->orderBy('full_name')
            ->get();

        return view('admin.students.print-cards', [
            'students' => $students,
            'classes' => $classes,
            'filters' => $request->only(['q', 'class_id', 'student_type']),
        ]);
    }

    private function filteredStudentsQuery(Request $request): Builder
    {
        return Student::query()
            ->with('schoolClass:id,name')
            ->when($request->filled('q'), static function (Builder $query) use ($request): void {
                $term = '%'.trim((string) $request->input('q')).'%';
                $query->where(static function (Builder $sub) use ($term): void {
                    $sub->where('full_name', 'like', $term)
                        ->orWhere('nis', 'like', $term);
                });
            })
            ->when($request->filled('class_id'), static function (Builder $query) use ($request): void {
                $query->where('class_id', (int) $request->input('class_id'));
            })
            ->when(in_array($request->input('student_type'), ['reguler', 'pondok'], true), static function (Builder $query) use ($request): void {
                $query->where('student_type', $request->input('student_type'));
            })
            ->when($request->input('suspended') === '1', static function (Builder $query): void {
                $query->where('is_suspended', true);
            });
    }
}

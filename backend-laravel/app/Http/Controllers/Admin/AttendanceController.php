<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Attendance;
use App\Models\SchoolClass;
use Carbon\Carbon;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Request;
use Illuminate\View\View;
use Throwable;

class AttendanceController extends Controller
{
    public function index(Request $request): View
    {
        $selectedDate = $this->resolveDate((string) $request->input('date', ''));
        $selectedStatus = (string) $request->input('status', '');
        $selectedClassId = $request->input('class_id');
        $selectedType = (string) $request->input('student_type', '');

        $scopedDateQuery = Attendance::query()
            ->where('attendance_date', $selectedDate)
            ->when($selectedClassId, static function (Builder $query) use ($selectedClassId): void {
                $query->whereHas('student', static fn (Builder $studentQuery) => $studentQuery->where('class_id', (int) $selectedClassId));
            })
            ->when(in_array($selectedType, ['reguler', 'pondok'], true), static function (Builder $query) use ($selectedType): void {
                $query->whereHas('student', static fn (Builder $studentQuery) => $studentQuery->where('student_type', $selectedType));
            });

        $dateSummary = (clone $scopedDateQuery)
            ->selectRaw('status, COUNT(*) as total')
            ->groupBy('status')
            ->pluck('total', 'status');

        $attendances = (clone $scopedDateQuery)
            ->when(in_array($selectedStatus, ['hadir', 'telat', 'izin', 'sakit', 'alpa'], true), static function (Builder $query) use ($selectedStatus): void {
                $query->where('status', $selectedStatus);
            })
            ->with(['student.schoolClass:id,name', 'verifier:id,name'])
            ->orderByDesc('updated_at')
            ->paginate(25)
            ->withQueryString();

        $classes = SchoolClass::query()->orderBy('grade_level')->orderBy('name')->get();

        return view('admin.attendances.index', [
            'attendances' => $attendances,
            'classes' => $classes,
            'dateSummary' => $dateSummary,
            'filters' => [
                'date' => $selectedDate,
                'status' => $selectedStatus,
                'class_id' => $selectedClassId,
                'student_type' => $selectedType,
            ],
        ]);
    }

    private function resolveDate(string $rawDate): string
    {
        $trimmed = trim($rawDate);
        if ($trimmed === '') {
            return now()->toDateString();
        }

        try {
            return Carbon::createFromFormat('Y-m-d', $trimmed)->toDateString();
        } catch (Throwable) {
            return now()->toDateString();
        }
    }
}

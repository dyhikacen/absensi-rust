<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Attendance;
use App\Models\SchoolClass;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Request;
use Illuminate\View\View;

class AttendanceController extends Controller
{
    public function index(Request $request): View
    {
        $selectedDate = (string) $request->input('date', now()->toDateString());
        $selectedStatus = (string) $request->input('status', '');
        $selectedClassId = $request->input('class_id');
        $selectedType = (string) $request->input('student_type', '');

        $baseQuery = Attendance::query()
            ->where('attendance_date', $selectedDate)
            ->when(in_array($selectedStatus, ['hadir', 'telat', 'izin', 'sakit', 'alpa'], true), static function (Builder $query) use ($selectedStatus): void {
                $query->where('status', $selectedStatus);
            })
            ->when($selectedClassId, static function (Builder $query) use ($selectedClassId): void {
                $query->whereHas('student', static fn (Builder $studentQuery) => $studentQuery->where('class_id', (int) $selectedClassId));
            })
            ->when(in_array($selectedType, ['reguler', 'pondok'], true), static function (Builder $query) use ($selectedType): void {
                $query->whereHas('student', static fn (Builder $studentQuery) => $studentQuery->where('student_type', $selectedType));
            });

        $attendances = (clone $baseQuery)
            ->with(['student.schoolClass:id,name', 'verifier:id,name'])
            ->orderByDesc('updated_at')
            ->paginate(25)
            ->withQueryString();

        $dateSummary = Attendance::query()
            ->where('attendance_date', $selectedDate)
            ->selectRaw('status, COUNT(*) as total')
            ->groupBy('status')
            ->pluck('total', 'status');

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
}

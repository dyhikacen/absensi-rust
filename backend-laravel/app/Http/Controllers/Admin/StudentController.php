<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Http\Requests\Web\StoreStudentRequest;
use App\Http\Requests\Web\ToggleSuspensionRequest;
use App\Http\Requests\Web\UpdateStudentRequest;
use App\Models\SchoolClass;
use App\Models\Student;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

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

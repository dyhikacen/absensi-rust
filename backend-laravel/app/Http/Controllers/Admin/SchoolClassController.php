<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Http\Requests\Web\StoreSchoolClassRequest;
use App\Http\Requests\Web\UpdateSchoolClassRequest;
use App\Models\SchoolClass;
use Illuminate\Http\RedirectResponse;
use Illuminate\View\View;

class SchoolClassController extends Controller
{
    public function index(): View
    {
        $classes = SchoolClass::query()
            ->withCount('students')
            ->orderBy('grade_level')
            ->orderBy('name')
            ->get();

        return view('admin.classes.index', compact('classes'));
    }

    public function store(StoreSchoolClassRequest $request): RedirectResponse
    {
        SchoolClass::query()->create($request->validated());

        return redirect()
            ->route('admin.classes.index')
            ->with('status', 'Kelas baru berhasil ditambahkan.');
    }

    public function update(UpdateSchoolClassRequest $request, SchoolClass $schoolClass): RedirectResponse
    {
        $schoolClass->update($request->validated());

        return redirect()
            ->route('admin.classes.index')
            ->with('status', "Kelas {$schoolClass->name} berhasil diperbarui.");
    }

    public function destroy(SchoolClass $schoolClass): RedirectResponse
    {
        if ($schoolClass->students()->exists()) {
            return redirect()
                ->route('admin.classes.index')
                ->with('error', "Kelas {$schoolClass->name} tidak dapat dihapus karena masih memiliki siswa terdaftar.");
        }

        $name = $schoolClass->name;
        $schoolClass->delete();

        return redirect()
            ->route('admin.classes.index')
            ->with('status', "Kelas {$name} berhasil dihapus.");
    }
}

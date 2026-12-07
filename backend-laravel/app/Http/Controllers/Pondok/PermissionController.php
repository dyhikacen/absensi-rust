<?php

namespace App\Http\Controllers\Pondok;

use App\Http\Controllers\Controller;
use App\Http\Requests\Web\StorePondokPermissionRequest;
use App\Models\Attendance;
use App\Models\PondokPermission;
use App\Models\Student;
use Carbon\CarbonPeriod;
use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\View\View;

class PermissionController extends Controller
{
    public function index(): View
    {
        $santriList = Student::query()
            ->with('schoolClass:id,name')
            ->where('student_type', 'pondok')
            ->where('is_active', true)
            ->orderBy('full_name')
            ->get();

        $permissions = PondokPermission::query()
            ->with(['student.schoolClass:id,name', 'submitter:id,name'])
            ->latest()
            ->paginate(15);

        return view('pondok.izin', [
            'santriList' => $santriList,
            'permissions' => $permissions,
            'today' => now()->toDateString(),
        ]);
    }

    public function store(StorePondokPermissionRequest $request): RedirectResponse
    {
        $validated = $request->validated();
        $userId = $request->user()->id;
        $student = Student::query()->findOrFail((int) $validated['student_id']);

        $result = DB::transaction(static function () use ($validated, $userId, $student): array {
            PondokPermission::query()->create([
                'student_id' => $student->id,
                'submitted_by' => $userId,
                'type' => $validated['type'],
                'start_date' => $validated['start_date'],
                'end_date' => $validated['end_date'],
                'reason' => $validated['reason'],
                'status' => 'approved',
            ]);

            $syncedDays = 0;
            $preservedScanDays = 0;
            $period = CarbonPeriod::create($validated['start_date'], $validated['end_date']);

            foreach ($period as $date) {
                $dateString = $date->toDateString();

                $existing = Attendance::query()
                    ->where('student_id', $student->id)
                    ->where('attendance_date', $dateString)
                    ->first();

                if ($existing instanceof Attendance && in_array($existing->status, ['hadir', 'telat'], true)) {
                    $preservedScanDays++;

                    continue;
                }

                Attendance::query()->updateOrCreate(
                    [
                        'student_id' => $student->id,
                        'attendance_date' => $dateString,
                    ],
                    [
                        'check_in_time' => null,
                        'status' => $validated['type'],
                        'source' => 'pondok_web',
                        'verified_by' => $userId,
                        'notes' => Str::limit($validated['reason'], 255),
                        'client_scan_uuid' => null,
                    ]
                );

                $syncedDays++;
            }

            return [
                'synced' => $syncedDays,
                'preserved' => $preservedScanDays,
            ];
        });

        $message = "Izin {$validated['type']} untuk {$student->full_name} berhasil dicatat ({$result['synced']} hari tersinkron ke absensi).";
        if ($result['preserved'] > 0) {
            $message .= " {$result['preserved']} hari yang sudah tercatat hadir/telat lewat QR tetap dipertahankan.";
        }

        return redirect()
            ->route('pondok.izin.index')
            ->with('status', $message);
    }
}

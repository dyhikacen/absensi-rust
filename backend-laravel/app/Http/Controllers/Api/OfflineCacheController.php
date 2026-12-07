<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Requests\Api\OfflineCacheRequest;
use App\Models\AttendanceSetting;
use App\Models\Student;
use Carbon\Carbon;
use Illuminate\Http\JsonResponse;
use Symfony\Component\HttpFoundation\Response;

class OfflineCacheController extends Controller
{
    /**
     * Return active students snapshot (and optional incremental updates) for Flutter offline validation.
     */
    public function students(OfflineCacheRequest $request): JsonResponse
    {
        $validated = $request->validated();

        $query = Student::query()
            ->with('schoolClass:id,name')
            ->where('is_active', true)
            ->orderBy('id');

        if (! empty($validated['updated_since'])) {
            $since = Carbon::parse($validated['updated_since'])->timezone(config('app.timezone'));
            $query->where('updated_at', '>=', $since);
        }

        $students = $query->get()->map(static fn (Student $student): array => [
            'id' => $student->id,
            'nis' => $student->nis,
            'qr_token' => $student->qr_token,
            'full_name' => $student->full_name,
            'class_name' => $student->schoolClass?->name ?? '-',
            'student_type' => $student->student_type,
            'is_suspended' => (bool) $student->is_suspended,
            'suspension_reason' => $student->suspension_reason,
        ])->values();

        return response()->json([
            'success' => true,
            'code' => 'OFFLINE_CACHE_READY',
            'message' => 'Data cache siswa berhasil diambil.',
            'data' => [
                'generated_at' => now()->toIso8601String(),
                'school_schedule' => AttendanceSetting::schedulePayload(),
                'total' => $students->count(),
                'students' => $students,
            ],
        ], Response::HTTP_OK);
    }
}

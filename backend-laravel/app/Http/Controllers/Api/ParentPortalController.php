<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Requests\Api\ParentDashboardRequest;
use App\Http\Requests\Api\ParentLoginRequest;
use App\Models\Student;
use App\Services\StudentAttendanceSummaryService;
use Carbon\Carbon;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Laravel\Sanctum\PersonalAccessToken;
use Symfony\Component\HttpFoundation\Response;

class ParentPortalController extends Controller
{
    public function login(ParentLoginRequest $request): JsonResponse
    {
        $validated = $request->validated();

        $student = Student::query()
            ->with('schoolClass:id,name')
            ->where('nis', $validated['nis'])
            ->first();

        if ($student === null) {
            return response()->json([
                'success' => false,
                'code' => 'INVALID_PARENT_CREDENTIALS',
                'message' => 'Siswa dengan NIS tersebut tidak ditemukan atau PIN tidak sesuai.',
                'data' => null,
            ], Response::HTTP_UNAUTHORIZED);
        }

        if (! $student->is_active) {
            return response()->json([
                'success' => false,
                'code' => 'STUDENT_INACTIVE',
                'message' => 'Akun siswa berstatus nonaktif. Silakan hubungi pihak sekolah.',
                'data' => null,
            ], Response::HTTP_FORBIDDEN);
        }

        $effectivePin = $student->effective_parent_pin;
        if (blank($effectivePin)) {
            return response()->json([
                'success' => false,
                'code' => 'BIRTH_DATE_NOT_SET',
                'message' => 'Tanggal lahir siswa belum diisi oleh admin sekolah sehingga login Portal Orang Tua belum aktif.',
                'data' => null,
            ], Response::HTTP_UNPROCESSABLE_ENTITY);
        }

        if (! hash_equals($effectivePin, (string) $validated['pin'])) {
            return response()->json([
                'success' => false,
                'code' => 'INVALID_PARENT_CREDENTIALS',
                'message' => 'NIS atau PIN tanggal lahir (DDMMYY) tidak sesuai.',
                'data' => null,
            ], Response::HTTP_UNAUTHORIZED);
        }

        $token = $student->createToken('parent-portal', ['parent:read'])->plainTextToken;

        return response()->json([
            'success' => true,
            'code' => 'PARENT_LOGIN_SUCCESS',
            'message' => 'Login Portal Orang Tua berhasil.',
            'data' => [
                'token' => $token,
                'token_type' => 'Bearer',
                'student' => [
                    'id' => $student->id,
                    'nis' => $student->nis,
                    'name' => $student->full_name,
                    'class_name' => $student->schoolClass?->name ?? '-',
                    'student_type' => $student->student_type,
                ],
            ],
        ], Response::HTTP_OK);
    }

    public function dashboard(
        ParentDashboardRequest $request,
        StudentAttendanceSummaryService $summaryService
    ): JsonResponse {
        $student = $this->resolveAuthenticatedStudent($request);
        if ($student === null) {
            return $this->forbiddenParentScopeResponse();
        }

        $student->loadMissing('schoolClass:id,name');

        $validated = $request->validated();
        $now = now();
        $month = isset($validated['month']) ? (int) $validated['month'] : (int) $now->month;
        $year = isset($validated['year']) ? (int) $validated['year'] : (int) $now->year;

        $baseMonth = Carbon::createFromDate($year, $month, 1);
        $startDate = $baseMonth->copy()->startOfMonth()->toDateString();
        $endDate = $baseMonth->copy()->endOfMonth()->toDateString();

        $report = $summaryService->buildReport($student, $startDate, $endDate);
        $today = $summaryService->todaySnapshot($student, $now->toDateString(), $report['late_threshold']);

        $histories = $report['history_rows']->map(static fn (array $row): array => [
            'date' => $row['attendance_date'],
            'day_name' => $row['day_name'],
            'scan_time' => $row['check_in_time'],
            'late_minutes' => $row['late_minutes'] ?? 0,
            'status' => $row['status_label'],
            'method' => $row['source_label'],
            'notes' => $row['notes'],
        ])->values();

        return response()->json([
            'success' => true,
            'code' => 'PARENT_DASHBOARD_FETCHED',
            'message' => 'Data kehadiran siswa berhasil dimuat.',
            'data' => [
                'student' => [
                    'name' => $student->full_name,
                    'nis' => $student->nis,
                    'class_name' => $student->schoolClass?->name ?? '-',
                    'student_type' => $student->student_type,
                ],
                'period' => [
                    'month' => $month,
                    'year' => $year,
                    'start_date' => $startDate,
                    'end_date' => $endDate,
                    'late_threshold' => $report['late_threshold_short'],
                ],
                'today' => $today,
                'summary' => [
                    'total_recorded' => $report['stats']['total_recorded'],
                    'attendance_percentage' => $report['stats']['attendance_rate'],
                    'hadir' => $report['stats']['hadir'],
                    'terlambat' => $report['stats']['telat'],
                    'izin_sakit' => $report['stats']['izin_sakit'],
                    'alpa' => $report['stats']['alpa'],
                    'total_late_minutes' => $report['stats']['late_minutes'],
                ],
                'histories' => $histories,
            ],
        ], Response::HTTP_OK);
    }

    public function logout(Request $request): JsonResponse
    {
        $student = $this->resolveAuthenticatedStudent($request);
        if ($student === null) {
            return $this->forbiddenParentScopeResponse();
        }

        $token = $student->currentAccessToken();
        if ($token instanceof PersonalAccessToken) {
            $token->delete();
        }

        return response()->json([
            'success' => true,
            'code' => 'PARENT_LOGOUT_SUCCESS',
            'message' => 'Logout Portal Orang Tua berhasil.',
            'data' => null,
        ], Response::HTTP_OK);
    }

    /**
     * Resolve the active Student exclusively from the Sanctum token to prevent IDOR.
     */
    private function resolveAuthenticatedStudent(Request $request): ?Student
    {
        $actor = $request->user();

        if (
            ! $actor instanceof Student
            || ! $actor->is_active
            || ! $actor->tokenCan('parent:read')
        ) {
            return null;
        }

        return $actor;
    }

    private function forbiddenParentScopeResponse(): JsonResponse
    {
        return response()->json([
            'success' => false,
            'code' => 'FORBIDDEN_PARENT_SCOPE',
            'message' => 'Akses ditolak: token tidak valid untuk Portal Orang Tua atau akun siswa nonaktif.',
            'data' => null,
        ], Response::HTTP_FORBIDDEN);
    }
}

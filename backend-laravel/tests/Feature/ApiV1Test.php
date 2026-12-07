<?php

namespace Tests\Feature;

use App\Models\Attendance;
use App\Models\SchoolClass;
use App\Models\Student;
use App\Models\User;
use App\Services\JwtService;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class ApiV1Test extends TestCase
{
    use RefreshDatabase;

    public function test_petugas_can_login_and_receive_valid_24h_hs256_jwt(): void
    {
        $this->seed(DatabaseSeeder::class);

        $response = $this->postJson('/api/v1/auth/login', [
            'email' => 'piket@sekolah.sch.id',
            'password' => 'password',
            'device_name' => 'Test-Device',
        ]);

        $response->assertOk()
            ->assertJsonPath('success', true)
            ->assertJsonPath('code', 'AUTH_LOGIN_SUCCESS')
            ->assertJsonPath('data.token_type', 'Bearer')
            ->assertJsonPath('data.expires_in', 86400)
            ->assertJsonPath('data.user.role', 'petugas')
            ->assertJsonPath('data.school_schedule.late_threshold_time', '07:00:00');

        $token = $response->json('data.token');
        $claims = app(JwtService::class)->verifyToken($token);

        $this->assertSame('petugas', $claims['role']);
        $this->assertSame('Petugas Piket Gerbang', $claims['name']);
        $this->assertArrayHasKey('sub', $claims);
        $this->assertArrayHasKey('iat', $claims);
        $this->assertArrayHasKey('exp', $claims);
        $this->assertSame(86400, (int) $claims['exp'] - (int) $claims['iat']);
    }

    public function test_pengurus_pondok_and_invalid_credentials_are_rejected_on_api_login(): void
    {
        $this->seed(DatabaseSeeder::class);

        $this->postJson('/api/v1/auth/login', [
            'email' => 'pondok@sekolah.sch.id',
            'password' => 'password',
        ])->assertForbidden()->assertJsonPath('code', 'ROLE_FORBIDDEN');

        $this->postJson('/api/v1/auth/login', [
            'email' => 'piket@sekolah.sch.id',
            'password' => 'wrong-password',
        ])->assertUnauthorized()->assertJsonPath('code', 'INVALID_CREDENTIALS');
    }

    public function test_offline_cache_requires_valid_petugas_or_admin_jwt(): void
    {
        $this->seed(DatabaseSeeder::class);

        $this->getJson('/api/v1/students/offline-cache')
            ->assertUnauthorized()
            ->assertJsonPath('code', 'UNAUTHORIZED');

        $pondokUser = User::query()->where('role', 'pengurus_pondok')->firstOrFail();
        $pondokToken = app(JwtService::class)->issueToken($pondokUser)['token'];

        $this->withToken($pondokToken)
            ->getJson('/api/v1/students/offline-cache')
            ->assertForbidden()
            ->assertJsonPath('code', 'FORBIDDEN_ROLE');

        $petugasUser = User::query()->where('role', 'petugas')->firstOrFail();
        $petugasToken = app(JwtService::class)->issueToken($petugasUser)['token'];

        $this->withToken($petugasToken)
            ->getJson('/api/v1/students/offline-cache')
            ->assertOk()
            ->assertJsonPath('success', true)
            ->assertJsonPath('code', 'OFFLINE_CACHE_READY')
            ->assertJsonPath('data.total', 4);
    }

    public function test_student_auto_generates_and_regenerates_secure_qr_token(): void
    {
        $class = SchoolClass::query()->create([
            'name' => 'XII-IPA-2',
            'grade_level' => 12,
        ]);

        $student = Student::query()->create([
            'class_id' => $class->id,
            'nis' => '2026999',
            'full_name' => 'Siswa Baru',
            'student_type' => 'reguler',
        ]);

        $this->assertSame(32, strlen($student->qr_token));
        $firstToken = $student->qr_token;

        $newToken = $student->regenerateQrToken();
        $this->assertSame(32, strlen($newToken));
        $this->assertNotSame($firstToken, $newToken);
    }

    public function test_auto_alpa_marks_absent_active_students_idempotently(): void
    {
        $this->seed(DatabaseSeeder::class);
        $today = now()->toDateString();

        // Zaki already has 'izin' today; Ahmad, Siti, Budi have no record yet
        $this->artisan('attendance:auto-alpa --force')->assertSuccessful();

        $this->assertDatabaseCount('attendances', 4);
        $this->assertSame(3, Attendance::query()->where('attendance_date', $today)->where('status', 'alpa')->where('source', 'cron_auto_alpa')->count());
        $this->assertSame(1, Attendance::query()->where('attendance_date', $today)->where('status', 'izin')->where('source', 'pondok_web')->count());

        // Re-running must remain idempotent
        $this->artisan('attendance:auto-alpa --force')->assertSuccessful();
        $this->assertDatabaseCount('attendances', 4);
    }
}

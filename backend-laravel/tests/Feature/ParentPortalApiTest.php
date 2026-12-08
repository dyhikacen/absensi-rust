<?php

namespace Tests\Feature;

use App\Models\Attendance;
use App\Models\AttendanceSetting;
use App\Models\SchoolClass;
use App\Models\Student;
use App\Models\User;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Laravel\Sanctum\PersonalAccessToken;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class ParentPortalApiTest extends TestCase
{
    use RefreshDatabase;

    public function test_student_auto_generates_six_digit_parent_pin_and_command_backfills_missing_pins(): void
    {
        $class = SchoolClass::query()->create(['name' => 'X-B', 'grade_level' => 10]);

        $autoStudent = Student::query()->create([
            'class_id' => $class->id,
            'nis' => '2026101',
            'full_name' => 'Siswa Auto PIN',
            'student_type' => 'reguler',
            'is_active' => true,
        ]);

        $this->assertMatchesRegularExpression('/^\d{6}$/', (string) $autoStudent->parent_pin);

        // Simulasikan siswa lama sebelum kolom parent_pin diisi.
        $legacyStudent = Student::query()->create([
            'class_id' => $class->id,
            'nis' => '2026102',
            'full_name' => 'Siswa Legacy',
            'student_type' => 'pondok',
            'is_active' => true,
        ]);
        DB::table('students')->where('id', $legacyStudent->id)->update(['parent_pin' => null]);

        $preservedPin = $autoStudent->parent_pin;

        $this->artisan('students:generate-parent-pins')
            ->assertExitCode(0);

        $autoStudent->refresh();
        $legacyStudent->refresh();

        $this->assertSame($preservedPin, $autoStudent->parent_pin);
        $this->assertMatchesRegularExpression('/^\d{6}$/', (string) $legacyStudent->parent_pin);
    }

    public function test_parent_login_validates_credentials_active_status_and_validation_rules(): void
    {
        $this->seed(DatabaseSeeder::class);

        $activeStudent = Student::query()->where('nis', '2026001')->firstOrFail();
        $activeStudent->update(['parent_pin' => '048291']);

        $inactiveStudent = Student::query()->where('nis', '2026002')->firstOrFail();
        $inactiveStudent->update([
            'parent_pin' => '123456',
            'is_active' => false,
        ]);

        // Validasi payload bukan 6 digit -> 422
        $this->postJson('/api/v1/parent/login', [
            'nis' => '2026001',
            'parent_pin' => '123',
        ])->assertUnprocessable()->assertJsonPath('code', 'VALIDATION_ERROR');

        // PIN salah -> 401
        $this->postJson('/api/v1/parent/login', [
            'nis' => '2026001',
            'parent_pin' => '999999',
        ])->assertUnauthorized()->assertJsonPath('code', 'INVALID_PARENT_CREDENTIALS');

        // Siswa nonaktif + PIN salah tetap 401 (tidak membocorkan status aktif)
        $this->postJson('/api/v1/parent/login', [
            'nis' => '2026002',
            'parent_pin' => '000000',
        ])->assertUnauthorized()->assertJsonPath('code', 'INVALID_PARENT_CREDENTIALS');

        // Siswa nonaktif + PIN benar -> 403 STUDENT_INACTIVE
        $this->postJson('/api/v1/parent/login', [
            'nis' => '2026002',
            'parent_pin' => '123456',
        ])->assertForbidden()->assertJsonPath('code', 'STUDENT_INACTIVE');

        // Siswa aktif + PIN benar (termasuk leading zero) -> 200 OK
        $response = $this->postJson('/api/v1/parent/login', [
            'nis' => '2026001',
            'parent_pin' => '048291',
        ]);

        $response->assertOk()
            ->assertJsonPath('success', true)
            ->assertJsonPath('code', 'PARENT_LOGIN_SUCCESS')
            ->assertJsonPath('data.token_type', 'Bearer')
            ->assertJsonPath('data.student.nis', '2026001')
            ->assertJsonPath('data.student.name', 'Ahmad Fauzi')
            ->assertJsonPath('data.student.class_name', 'X-A')
            ->assertJsonPath('data.student.student_type', 'pondok');

        $this->assertNotEmpty($response->json('data.token'));
    }

    public function test_parent_dashboard_enforces_strict_anti_idor_and_returns_expected_summary(): void
    {
        $this->seed(DatabaseSeeder::class);

        AttendanceSetting::query()->where('id', 1)->update([
            'late_threshold_time' => '07:00:00',
        ]);

        $studentA = Student::query()->where('nis', '2026001')->firstOrFail();
        $studentA->update(['parent_pin' => '654321']);

        $studentB = Student::query()->where('nis', '2026002')->firstOrFail();

        $todayDate = now()->toDateString();
        $yesterdayDate = now()->subDay()->toDateString();
        $twoDaysAgoDate = now()->subDays(2)->toDateString();

        Attendance::query()->create([
            'student_id' => $studentA->id,
            'attendance_date' => $todayDate,
            'check_in_time' => '07:14:00',
            'status' => 'telat',
            'source' => 'rust_scan',
            'notes' => null,
        ]);

        if (substr($yesterdayDate, 0, 7) === substr($todayDate, 0, 7)) {
            Attendance::query()->create([
                'student_id' => $studentA->id,
                'attendance_date' => $yesterdayDate,
                'check_in_time' => '06:45:00',
                'status' => 'hadir',
                'source' => 'rust_offline_sync',
                'notes' => null,
            ]);
        }

        if (substr($twoDaysAgoDate, 0, 7) === substr($todayDate, 0, 7)) {
            Attendance::query()->create([
                'student_id' => $studentA->id,
                'attendance_date' => $twoDaysAgoDate,
                'check_in_time' => null,
                'status' => 'izin',
                'source' => 'pondok_web',
                'notes' => 'Pulang izin keluarga',
            ]);
        }

        Attendance::query()->create([
            'student_id' => $studentB->id,
            'attendance_date' => $todayDate,
            'check_in_time' => '06:30:00',
            'status' => 'hadir',
            'source' => 'rust_scan',
            'notes' => 'Seharusnya tidak terlihat oleh studentA',
        ]);

        // Unauthenticated -> 401 JSON
        $this->getJson('/api/v1/parent/dashboard')
            ->assertUnauthorized()
            ->assertJsonPath('code', 'UNAUTHORIZED');

        // Login sebagai studentA
        $login = $this->postJson('/api/v1/parent/login', [
            'nis' => $studentA->nis,
            'parent_pin' => '654321',
        ])->assertOk();

        $token = (string) $login->json('data.token');

        // IDOR attempt: mengirim student_id milik studentB harus tetap mengembalikan data studentA saja
        $dashboard = $this->withToken($token)->getJson('/api/v1/parent/dashboard?student_id='.$studentB->id);

        $dashboard->assertOk()
            ->assertJsonPath('success', true)
            ->assertJsonPath('code', 'PARENT_DASHBOARD_FETCHED')
            ->assertJsonPath('data.student.nis', '2026001')
            ->assertJsonPath('data.student.name', 'Ahmad Fauzi')
            ->assertJsonPath('data.today.date', $todayDate)
            ->assertJsonPath('data.today.status', 'Terlambat')
            ->assertJsonPath('data.today.scan_time', '07:14:00')
            ->assertJsonPath('data.today.late_minutes', 14)
            ->assertJsonPath('data.summary.terlambat', 1)
            ->assertJsonPath('data.summary.total_late_minutes', 14);

        $histories = $dashboard->json('data.histories');
        $this->assertNotEmpty($histories);
        $this->assertSame($todayDate, $histories[0]['date']);
        $this->assertSame('Terlambat', $histories[0]['status']);
        $this->assertSame('Scan QR Real-time', $histories[0]['method']);

        // Cek bulan lain tanpa catatan
        $this->withToken($token)
            ->getJson('/api/v1/parent/dashboard?month=1&year=2025')
            ->assertOk()
            ->assertJsonPath('data.summary.total_recorded', 0)
            ->assertJsonPath('data.summary.attendance_percentage', 0)
            ->assertJsonCount(0, 'data.histories');

        // Token tanpa ability parent:read ditolak 403
        Sanctum::actingAs($studentA, ['other:ability']);
        $this->getJson('/api/v1/parent/dashboard')
            ->assertForbidden()
            ->assertJsonPath('code', 'FORBIDDEN_PARENT_SCOPE');

        // Siswa yang belum memiliki catatan hari ini mengembalikan status "Belum Scan"
        Sanctum::actingAs($studentB, ['parent:read']);
        Attendance::query()->where('student_id', $studentB->id)->delete();

        $this->getJson('/api/v1/parent/dashboard')
            ->assertOk()
            ->assertJsonPath('data.today.status', 'Belum Scan')
            ->assertJsonPath('data.today.scan_time', null)
            ->assertJsonPath('data.today.late_minutes', 0);
    }

    public function test_parent_logout_and_admin_reset_parent_pin_revoke_tokens(): void
    {
        $this->seed(DatabaseSeeder::class);

        $admin = User::query()->where('role', 'admin')->firstOrFail();
        $student = Student::query()->where('nis', '2026001')->firstOrFail();
        $student->update(['parent_pin' => '112233']);

        $login = $this->postJson('/api/v1/parent/login', [
            'nis' => $student->nis,
            'parent_pin' => '112233',
        ])->assertOk();

        $token = (string) $login->json('data.token');
        $this->assertSame(1, PersonalAccessToken::query()->count());

        $this->withToken($token)
            ->postJson('/api/v1/parent/logout')
            ->assertOk()
            ->assertJsonPath('code', 'PARENT_LOGOUT_SUCCESS');

        $this->assertSame(0, PersonalAccessToken::query()->count());

        app('auth')->forgetGuards();

        $this->withToken($token)
            ->getJson('/api/v1/parent/dashboard')
            ->assertUnauthorized();

        // Login ulang lalu admin melakukan Reset PIN via Web -> PIN berubah & token lama dicabut
        $relogin = $this->postJson('/api/v1/parent/login', [
            'nis' => $student->nis,
            'parent_pin' => '112233',
        ])->assertOk();
        $reloginToken = (string) $relogin->json('data.token');
        $this->assertSame(1, PersonalAccessToken::query()->count());

        $this->actingAs($admin)
            ->get('/admin/students')
            ->assertOk()
            ->assertSee('112233');

        $this->actingAs($admin)
            ->get('/admin/students/'.$student->id.'/statistik')
            ->assertOk()
            ->assertSee('112233');

        $this->actingAs($admin)
            ->post('/admin/students/'.$student->id.'/reset-parent-pin', ['redirect_to' => 'stats'])
            ->assertRedirect('/admin/students/'.$student->id.'/statistik');

        $student->refresh();
        $this->assertMatchesRegularExpression('/^\d{6}$/', (string) $student->parent_pin);
        $this->assertSame(0, PersonalAccessToken::query()->count());

        app('auth')->forgetGuards();
        $this->withToken($reloginToken)
            ->getJson('/api/v1/parent/dashboard')
            ->assertUnauthorized();
    }
}

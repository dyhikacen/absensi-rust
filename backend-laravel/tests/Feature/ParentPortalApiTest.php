<?php

namespace Tests\Feature;

use App\Models\Attendance;
use App\Models\AttendanceSetting;
use App\Models\SchoolClass;
use App\Models\Student;
use App\Models\User;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Laravel\Sanctum\PersonalAccessToken;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class ParentPortalApiTest extends TestCase
{
    use RefreshDatabase;

    public function test_student_computes_effective_parent_pin_from_birth_date_and_respects_override(): void
    {
        $class = SchoolClass::query()->create(['name' => 'X-B', 'grade_level' => 10]);

        $student = Student::query()->create([
            'class_id' => $class->id,
            'nis' => '2026101',
            'full_name' => 'Siswa Tanggal Lahir',
            'birth_date' => '2007-08-17',
            'student_type' => 'reguler',
            'is_active' => true,
        ]);

        $this->assertNull($student->parent_pin);
        $this->assertSame('170807', $student->effective_parent_pin);

        $student->update(['parent_pin' => '998877']);
        $student->refresh();

        $this->assertSame('998877', $student->effective_parent_pin);
        $this->assertTrue($student->hasCustomParentPinOverride());

        $student->clearParentPinOverride();
        $this->assertSame('170807', $student->effective_parent_pin);
    }

    public function test_parent_login_validates_ddmmyy_pin_separators_override_and_missing_birth_date(): void
    {
        $this->seed(DatabaseSeeder::class);

        $class = SchoolClass::query()->where('name', 'X-A')->firstOrFail();

        $noBirthDateStudent = Student::query()->create([
            'class_id' => $class->id,
            'nis' => '2026999',
            'full_name' => 'Tanpa Tanggal Lahir',
            'birth_date' => null,
            'student_type' => 'reguler',
            'is_active' => true,
        ]);

        $inactiveStudent = Student::query()->where('nis', '2026002')->firstOrFail();
        $inactiveStudent->update([
            'birth_date' => '2008-05-12',
            'is_active' => false,
        ]);

        // Format bukan 6 digit -> 422 VALIDATION_ERROR
        $this->postJson('/api/v1/parent/login', [
            'nis' => '2026001',
            'pin' => '123',
        ])->assertUnprocessable()->assertJsonPath('code', 'VALIDATION_ERROR');

        // Siswa tidak ada -> 401
        $this->postJson('/api/v1/parent/login', [
            'nis' => '9999999',
            'pin' => '170807',
        ])->assertUnauthorized()->assertJsonPath('code', 'INVALID_PARENT_CREDENTIALS');

        // Siswa belum punya birth_date maupun override -> 422 BIRTH_DATE_NOT_SET
        $this->postJson('/api/v1/parent/login', [
            'nis' => $noBirthDateStudent->nis,
            'pin' => '170807',
        ])->assertUnprocessable()->assertJsonPath('code', 'BIRTH_DATE_NOT_SET');

        // Siswa nonaktif -> 403 STUDENT_INACTIVE
        $this->postJson('/api/v1/parent/login', [
            'nis' => '2026002',
            'pin' => '120508',
        ])->assertForbidden()->assertJsonPath('code', 'STUDENT_INACTIVE');

        // PIN salah -> 401
        $this->postJson('/api/v1/parent/login', [
            'nis' => '2026001',
            'pin' => '999999',
        ])->assertUnauthorized()->assertJsonPath('code', 'INVALID_PARENT_CREDENTIALS');

        // Login sukses dengan tanggal lahir format DD/MM/YY (karakter / dibersihkan)
        $response = $this->postJson('/api/v1/parent/login', [
            'nis' => '2026001',
            'pin' => '17/08/07',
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

        // Alias `parent_pin` dengan tanda `-` juga diterima
        $this->postJson('/api/v1/parent/login', [
            'nis' => '2026001',
            'parent_pin' => '17-08-07',
        ])->assertOk();

        // Jika admin memberi PIN kustom override, DDMMYY lama ditolak & override berlaku
        $ahmad = Student::query()->where('nis', '2026001')->firstOrFail();
        $ahmad->update(['parent_pin' => '048291']);

        $this->postJson('/api/v1/parent/login', [
            'nis' => '2026001',
            'pin' => '170807',
        ])->assertUnauthorized();

        $this->postJson('/api/v1/parent/login', [
            'nis' => '2026001',
            'pin' => '048291',
        ])->assertOk();
    }

    public function test_parent_dashboard_enforces_strict_anti_idor_and_returns_expected_summary(): void
    {
        $this->seed(DatabaseSeeder::class);

        AttendanceSetting::query()->where('id', 1)->update([
            'late_threshold_time' => '07:00:00',
        ]);

        $studentA = Student::query()->where('nis', '2026001')->firstOrFail();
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

        // Login sebagai studentA memakai tanggal lahir DDMMYY (2007-08-17 -> 170807)
        $login = $this->postJson('/api/v1/parent/login', [
            'nis' => $studentA->nis,
            'pin' => '170807',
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

    public function test_parent_logout_admin_stats_pin_display_and_csv_import_with_birth_dates(): void
    {
        $this->seed(DatabaseSeeder::class);

        $admin = User::query()->where('role', 'admin')->firstOrFail();
        $student = Student::query()->where('nis', '2026001')->firstOrFail();

        $login = $this->postJson('/api/v1/parent/login', [
            'nis' => $student->nis,
            'pin' => '170807',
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

        // Admin melihat DDMMYY di statistik & daftar siswa
        $this->actingAs($admin)
            ->get('/admin/students/'.$student->id.'/statistik')
            ->assertOk()
            ->assertSee('17/08/2007')
            ->assertSee('170807')
            ->assertSee('Default DDMMYY');

        // Buat override acak -> cek pengembalian ke DDMMYY mencabut token aktif
        $relogin = $this->postJson('/api/v1/parent/login', [
            'nis' => $student->nis,
            'pin' => '170807',
        ])->assertOk();
        $reloginToken = (string) $relogin->json('data.token');

        $this->actingAs($admin)
            ->post('/admin/students/'.$student->id.'/reset-parent-pin', [
                'redirect_to' => 'stats',
                'mode' => 'random',
            ])
            ->assertRedirect('/admin/students/'.$student->id.'/statistik');

        $student->refresh();
        $this->assertMatchesRegularExpression('/^\d{6}$/', (string) $student->parent_pin);
        $this->assertSame(0, PersonalAccessToken::query()->count());

        app('auth')->forgetGuards();
        $this->withToken($reloginToken)
            ->getJson('/api/v1/parent/dashboard')
            ->assertUnauthorized();

        // Kembalikan ke default DDMMYY
        $this->actingAs($admin)
            ->post('/admin/students/'.$student->id.'/reset-parent-pin', [
                'redirect_to' => 'stats',
                'mode' => 'default',
            ])
            ->assertRedirect('/admin/students/'.$student->id.'/statistik');

        $student->refresh();
        $this->assertNull($student->parent_pin);
        $this->assertSame('170807', $student->effective_parent_pin);

        // Uji Import CSV siswa dengan format tanggal YYYY-MM-DD, DD/MM/YYYY, dan serial Excel
        $csvContent = implode("\n", [
            'nis,nama_lengkap,kelas,tipe_siswa,tanggal_lahir,parent_pin,aktif',
            '2026501,Siswa ISO Date,X-A,reguler,2008-01-09,,1',
            '2026502,Siswa Slash Date,XI-IPA-1,pondok,17/08/2007,,1',
            '2026503,Siswa Excel Serial,X-A,reguler,39311,,1',
        ]);

        $csvFile = UploadedFile::fake()->createWithContent('siswa.csv', $csvContent);

        $this->actingAs($admin)
            ->post('/admin/students/import', ['file' => $csvFile])
            ->assertRedirect('/admin/students');

        $this->assertSame('090108', Student::query()->where('nis', '2026501')->firstOrFail()->effective_parent_pin);
        $this->assertSame('170807', Student::query()->where('nis', '2026502')->firstOrFail()->effective_parent_pin);
        $this->assertSame('170807', Student::query()->where('nis', '2026503')->firstOrFail()->effective_parent_pin);
    }
}

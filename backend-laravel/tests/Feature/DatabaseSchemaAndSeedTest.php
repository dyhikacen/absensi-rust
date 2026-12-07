<?php

namespace Tests\Feature;

use App\Models\Attendance;
use App\Models\AttendanceSetting;
use App\Models\PondokPermission;
use App\Models\SchoolClass;
use App\Models\Student;
use App\Models\User;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Tests\TestCase;

class DatabaseSchemaAndSeedTest extends TestCase
{
    use RefreshDatabase;

    public function test_database_seeder_populates_deterministic_data_and_relationships(): void
    {
        $this->seed(DatabaseSeeder::class);

        $this->assertDatabaseCount('users', 3);
        $this->assertDatabaseCount('classes', 2);
        $this->assertDatabaseCount('students', 4);
        $this->assertDatabaseCount('attendance_settings', 1);
        $this->assertDatabaseCount('pondok_permissions', 1);
        $this->assertDatabaseCount('attendances', 1);

        $admin = User::query()->where('email', 'admin@sekolah.sch.id')->firstOrFail();
        $petugas = User::query()->where('email', 'piket@sekolah.sch.id')->firstOrFail();
        $pondok = User::query()->where('email', 'pondok@sekolah.sch.id')->firstOrFail();

        $this->assertSame('admin', $admin->role);
        $this->assertSame('petugas', $petugas->role);
        $this->assertSame('pengurus_pondok', $pondok->role);
        $this->assertTrue($admin->is_active);
        $this->assertTrue(Hash::check('password', $petugas->password));

        $classXA = SchoolClass::query()->where('name', 'X-A')->firstOrFail();
        $classXIA1 = SchoolClass::query()->where('name', 'XI-IPA-1')->firstOrFail();
        $this->assertSame(10, $classXA->grade_level);
        $this->assertSame(11, $classXIA1->grade_level);
        $this->assertCount(2, $classXA->students);
        $this->assertCount(2, $classXIA1->students);

        $setting = AttendanceSetting::query()->firstOrFail();
        $this->assertSame('06:00:00', $setting->check_in_start);
        $this->assertSame('07:00:00', $setting->late_threshold_time);
        $this->assertSame('14:00:00', $setting->auto_alpa_time);
        $this->assertTrue($setting->is_school_day);

        $budi = Student::query()->where('qr_token', 'TEST_QR_SKORSING_03')->firstOrFail();
        $this->assertTrue($budi->is_suspended);
        $this->assertSame('Masa skorsing 3 hari', $budi->suspension_reason);
        $this->assertSame('XI-IPA-1', $budi->schoolClass->name);

        $zaki = Student::query()->where('qr_token', 'TEST_QR_IZIN_04')->firstOrFail();
        $this->assertSame('pondok', $zaki->student_type);
        $this->assertCount(1, $zaki->pondokPermissions);
        $this->assertCount(1, $zaki->attendances);

        $permission = PondokPermission::query()->firstOrFail();
        $this->assertSame($zaki->id, $permission->student->id);
        $this->assertSame($pondok->id, $permission->submitter->id);
        $this->assertSame('izin', $permission->type);
        $this->assertSame('approved', $permission->status);

        $attendance = Attendance::query()->firstOrFail();
        $this->assertSame($zaki->id, $attendance->student->id);
        $this->assertSame($pondok->id, $attendance->verifier->id);
        $this->assertSame('izin', $attendance->status);
        $this->assertSame('pondok_web', $attendance->source);
        $this->assertSame(now()->toDateString(), $attendance->attendance_date->toDateString());
    }

    public function test_attendances_enforces_unique_student_per_date(): void
    {
        $this->seed(DatabaseSeeder::class);

        $zaki = Student::query()->where('qr_token', 'TEST_QR_IZIN_04')->firstOrFail();
        $petugas = User::query()->where('role', 'petugas')->firstOrFail();
        $today = now()->toDateString();

        $this->expectException(QueryException::class);

        Attendance::query()->create([
            'student_id' => $zaki->id,
            'attendance_date' => $today,
            'check_in_time' => '06:30:00',
            'status' => 'hadir',
            'source' => 'rust_scan',
            'verified_by' => $petugas->id,
            'client_scan_uuid' => '550e8400-e29b-41d4-a716-446655440001',
        ]);
    }

    public function test_attendances_enforces_unique_client_scan_uuid(): void
    {
        $this->seed(DatabaseSeeder::class);

        $ahmad = Student::query()->where('qr_token', 'TEST_QR_PONDOK_01')->firstOrFail();
        $siti = Student::query()->where('qr_token', 'TEST_QR_REGULER_02')->firstOrFail();
        $petugas = User::query()->where('role', 'petugas')->firstOrFail();
        $today = now()->toDateString();
        $uuid = '550e8400-e29b-41d4-a716-446655440099';

        Attendance::query()->create([
            'student_id' => $ahmad->id,
            'attendance_date' => $today,
            'check_in_time' => '06:45:00',
            'status' => 'hadir',
            'source' => 'rust_scan',
            'verified_by' => $petugas->id,
            'client_scan_uuid' => $uuid,
        ]);

        $this->expectException(QueryException::class);
        Attendance::query()->create([
            'student_id' => $siti->id,
            'attendance_date' => $today,
            'check_in_time' => '06:46:00',
            'status' => 'hadir',
            'source' => 'rust_scan',
            'verified_by' => $petugas->id,
            'client_scan_uuid' => $uuid,
        ]);
    }
}

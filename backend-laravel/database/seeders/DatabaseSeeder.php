<?php

namespace Database\Seeders;

use App\Models\Attendance;
use App\Models\AttendanceSetting;
use App\Models\PondokPermission;
use App\Models\SchoolClass;
use App\Models\Student;
use App\Models\User;
use Illuminate\Database\Console\Seeds\WithoutModelEvents;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;

class DatabaseSeeder extends Seeder
{
    use WithoutModelEvents;

    /**
     * Seed the application's database with deterministic test fixtures.
     */
    public function run(): void
    {
        DB::transaction(function (): void {
            $passwordHash = Hash::make('password');

            User::query()->updateOrCreate(
                ['email' => 'admin@sekolah.sch.id'],
                [
                    'name' => 'Kepala Sekolah',
                    'email_verified_at' => now(),
                    'password' => $passwordHash,
                    'role' => 'admin',
                    'is_active' => true,
                ]
            );

            User::query()->updateOrCreate(
                ['email' => 'piket@sekolah.sch.id'],
                [
                    'name' => 'Petugas Piket Gerbang',
                    'email_verified_at' => now(),
                    'password' => $passwordHash,
                    'role' => 'petugas',
                    'is_active' => true,
                ]
            );

            $pengurusPondok = User::query()->updateOrCreate(
                ['email' => 'pondok@sekolah.sch.id'],
                [
                    'name' => 'Pengurus Asrama Putra',
                    'email_verified_at' => now(),
                    'password' => $passwordHash,
                    'role' => 'pengurus_pondok',
                    'is_active' => true,
                ]
            );

            $classXA = SchoolClass::query()->updateOrCreate(
                ['name' => 'X-A'],
                ['grade_level' => 10]
            );

            $classXIA1 = SchoolClass::query()->updateOrCreate(
                ['name' => 'XI-IPA-1'],
                ['grade_level' => 11]
            );

            AttendanceSetting::query()->updateOrCreate(
                ['id' => 1],
                [
                    'check_in_start' => '06:00:00',
                    'late_threshold_time' => '07:00:00',
                    'auto_alpa_time' => '14:00:00',
                    'is_school_day' => true,
                ]
            );

            Student::query()->updateOrCreate(
                ['nis' => '2026001'],
                [
                    'class_id' => $classXA->id,
                    'qr_token' => 'TEST_QR_PONDOK_01',
                    'full_name' => 'Ahmad Fauzi',
                    'student_type' => 'pondok',
                    'is_suspended' => false,
                    'suspension_reason' => null,
                    'is_active' => true,
                ]
            );

            Student::query()->updateOrCreate(
                ['nis' => '2026002'],
                [
                    'class_id' => $classXA->id,
                    'qr_token' => 'TEST_QR_REGULER_02',
                    'full_name' => 'Siti Aminah',
                    'student_type' => 'reguler',
                    'is_suspended' => false,
                    'suspension_reason' => null,
                    'is_active' => true,
                ]
            );

            Student::query()->updateOrCreate(
                ['nis' => '2026003'],
                [
                    'class_id' => $classXIA1->id,
                    'qr_token' => 'TEST_QR_SKORSING_03',
                    'full_name' => 'Budi Santoso',
                    'student_type' => 'reguler',
                    'is_suspended' => true,
                    'suspension_reason' => 'Masa skorsing 3 hari',
                    'is_active' => true,
                ]
            );

            $zaki = Student::query()->updateOrCreate(
                ['nis' => '2026004'],
                [
                    'class_id' => $classXIA1->id,
                    'qr_token' => 'TEST_QR_IZIN_04',
                    'full_name' => 'Zaki Mubarak',
                    'student_type' => 'pondok',
                    'is_suspended' => false,
                    'suspension_reason' => null,
                    'is_active' => true,
                ]
            );

            $today = now()->toDateString();
            $permissionReason = 'Izin kegiatan keluarga pondok (data uji coba seeder)';

            PondokPermission::query()->updateOrCreate(
                [
                    'student_id' => $zaki->id,
                    'start_date' => $today,
                    'end_date' => $today,
                ],
                [
                    'submitted_by' => $pengurusPondok->id,
                    'type' => 'izin',
                    'reason' => $permissionReason,
                    'status' => 'approved',
                ]
            );

            Attendance::query()->updateOrCreate(
                [
                    'student_id' => $zaki->id,
                    'attendance_date' => $today,
                ],
                [
                    'check_in_time' => null,
                    'status' => 'izin',
                    'source' => 'pondok_web',
                    'verified_by' => $pengurusPondok->id,
                    'notes' => $permissionReason,
                    'client_scan_uuid' => null,
                ]
            );

            // Pastikan seluruh siswa (termasuk baris yang sudah ada sebelumnya) memiliki PIN Portal Orang Tua 6 digit.
            Student::query()
                ->where(function ($query): void {
                    $query->whereNull('parent_pin')
                        ->orWhere('parent_pin', '');
                })
                ->orderBy('id')
                ->each(function (Student $student): void {
                    $student->parent_pin = Student::generateParentPin();
                    $student->save();
                });
        });
    }
}

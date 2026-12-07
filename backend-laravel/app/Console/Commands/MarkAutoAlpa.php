<?php

namespace App\Console\Commands;

use App\Models\AttendanceSetting;
use App\Models\Student;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;

class MarkAutoAlpa extends Command
{
    /**
     * The name and signature of the console command.
     *
     * @var string
     */
    protected $signature = 'attendance:auto-alpa {--force : Jalankan meskipun waktu saat ini belum melewati auto_alpa_time}';

    /**
     * The console command description.
     *
     * @var string
     */
    protected $description = 'Tandai siswa aktif yang belum memiliki catatan kehadiran hari ini sebagai alpa setelah jam pulang sekolah.';

    /**
     * Execute the console command.
     */
    public function handle(): int
    {
        $setting = AttendanceSetting::query()->orderBy('id')->first();

        if (! $setting instanceof AttendanceSetting) {
            $this->warn('Pengaturan attendance_settings belum tersedia.');

            return self::SUCCESS;
        }

        if (! $setting->is_school_day) {
            $this->info('Hari ini bukan hari sekolah aktif (is_school_day = false). Auto-Alpa dilewati.');

            return self::SUCCESS;
        }

        $now = now();
        $currentTime = $now->format('H:i:s');

        if (! $this->option('force') && $currentTime < $setting->auto_alpa_time) {
            $this->info("Waktu saat ini ({$currentTime}) belum melewati auto_alpa_time ({$setting->auto_alpa_time}).");

            return self::SUCCESS;
        }

        $today = $now->toDateString();
        $timestamp = $now->toDateTimeString();
        $insertedTotal = 0;

        Student::query()
            ->where('is_active', true)
            ->whereDoesntHave('attendances', static function ($query) use ($today): void {
                $query->where('attendance_date', $today);
            })
            ->select('id')
            ->orderBy('id')
            ->chunkById(500, static function ($students) use ($today, $timestamp, &$insertedTotal): void {
                $rows = [];
                foreach ($students as $student) {
                    $rows[] = [
                        'student_id' => $student->id,
                        'attendance_date' => $today,
                        'check_in_time' => null,
                        'status' => 'alpa',
                        'source' => 'cron_auto_alpa',
                        'verified_by' => null,
                        'notes' => 'Ditandai otomatis oleh sistem pada jam pulang sekolah.',
                        'client_scan_uuid' => null,
                        'created_at' => $timestamp,
                        'updated_at' => $timestamp,
                    ];
                }

                if ($rows !== []) {
                    $insertedTotal += DB::table('attendances')->insertOrIgnore($rows);
                }
            });

        $this->info("Auto-Alpa selesai untuk tanggal {$today}. Total ditandai alpa: {$insertedTotal} siswa.");

        return self::SUCCESS;
    }
}

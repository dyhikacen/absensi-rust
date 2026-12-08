<?php

namespace App\Console\Commands;

use App\Models\Student;
use Illuminate\Console\Command;

class GenerateStudentParentPins extends Command
{
    /**
     * The name and signature of the console command.
     *
     * @var string
     */
    protected $signature = 'students:generate-parent-pins {--force : Generate ulang parent_pin untuk seluruh siswa}';

    /**
     * The console command description.
     *
     * @var string
     */
    protected $description = 'Mengisi parent_pin 6 digit acak untuk data siswa yang belum memiliki PIN akses orang tua.';

    /**
     * Execute the console command.
     */
    public function handle(): int
    {
        $force = (bool) $this->option('force');

        $query = Student::query()->orderBy('id');

        if (! $force) {
            $query->where(function ($sub): void {
                $sub->whereNull('parent_pin')
                    ->orWhere('parent_pin', '');
            });
        }

        $updated = 0;

        $query->chunkById(200, function ($students) use (&$updated, $force): void {
            foreach ($students as $student) {
                if ($force) {
                    $student->regenerateParentPin();
                } else {
                    $student->parent_pin = Student::generateParentPin();
                    $student->save();
                }

                $updated++;
            }
        });

        $this->info("Berhasil mengisi parent_pin untuk {$updated} siswa.");

        return self::SUCCESS;
    }
}

<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        Schema::table('students', function (Blueprint $table): void {
            $table->string('parent_pin', 6)->nullable()->after('qr_token');
            $table->index(['nis', 'parent_pin'], 'idx_students_nis_parent_pin');
        });

        // Isi otomatis parent_pin 6 digit acak untuk data siswa lama yang belum memilikinya.
        DB::table('students')
            ->select(['id'])
            ->where(function ($query): void {
                $query->whereNull('parent_pin')
                    ->orWhere('parent_pin', '');
            })
            ->orderBy('id')
            ->chunkById(200, function ($rows): void {
                $now = now();

                foreach ($rows as $row) {
                    DB::table('students')
                        ->where('id', $row->id)
                        ->update([
                            'parent_pin' => str_pad((string) random_int(0, 999999), 6, '0', STR_PAD_LEFT),
                            'updated_at' => $now,
                        ]);
                }
            });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('students', function (Blueprint $table): void {
            $table->dropIndex('idx_students_nis_parent_pin');
            $table->dropColumn('parent_pin');
        });
    }
};

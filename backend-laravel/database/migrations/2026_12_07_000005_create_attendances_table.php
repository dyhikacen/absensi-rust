<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        Schema::create('attendances', function (Blueprint $table) {
            $table->id();
            $table->foreignId('student_id')
                ->constrained('students')
                ->cascadeOnUpdate()
                ->cascadeOnDelete();
            $table->date('attendance_date')->index('idx_attendances_date');
            $table->time('check_in_time')->nullable();
            $table->enum('status', ['hadir', 'telat', 'izin', 'sakit', 'alpa'])
                ->index('idx_attendances_status');
            $table->enum('source', ['rust_scan', 'rust_offline_sync', 'pondok_web', 'cron_auto_alpa']);
            $table->foreignId('verified_by')
                ->nullable()
                ->constrained('users')
                ->cascadeOnUpdate()
                ->nullOnDelete();
            $table->string('notes', 255)->nullable();
            $table->string('client_scan_uuid', 64)
                ->nullable()
                ->unique('uq_attendances_client_scan_uuid');
            $table->timestamps();

            $table->unique(['student_id', 'attendance_date'], 'uq_attendances_student_date');
            $table->index(['attendance_date', 'status'], 'idx_attendances_date_status');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('attendances');
    }
};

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
        Schema::create('students', function (Blueprint $table) {
            $table->id();
            $table->foreignId('class_id')
                ->constrained('classes')
                ->cascadeOnUpdate()
                ->restrictOnDelete();
            $table->string('nis', 30)->unique('uq_students_nis');
            $table->string('qr_token', 64)->unique('uq_students_qr_token');
            $table->string('full_name', 150);
            $table->enum('student_type', ['reguler', 'pondok'])
                ->default('reguler')
                ->index('idx_students_type');
            $table->boolean('is_suspended')
                ->default(false)
                ->index('idx_students_is_suspended');
            $table->string('suspension_reason', 255)->nullable();
            $table->boolean('is_active')
                ->default(true)
                ->index('idx_students_is_active');
            $table->timestamps();
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('students');
    }
};

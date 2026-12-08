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
        Schema::table('students', function (Blueprint $table): void {
            $table->string('parent_pin', 6)->nullable()->after('qr_token');
            $table->index(['nis', 'parent_pin'], 'idx_students_nis_parent_pin');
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

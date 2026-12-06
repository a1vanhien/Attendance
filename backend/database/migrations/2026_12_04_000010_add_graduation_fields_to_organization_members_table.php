<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Thêm thông tin TỐT NGHIỆP cho thành viên theo khóa.
 *
 * - `course_program_id` : khóa mà thành viên theo học (null = chưa gán).
 * - `graduated_at`       : thời điểm đánh dấu tốt nghiệp (null = chưa tốt nghiệp).
 *
 * Khi khóa kết thúc, các thành viên trong lớp của khóa đó được đánh dấu
 * `status = 'graduated'` + ghi `graduated_at`.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('organization_members', function (Blueprint $table): void {
            $table->foreignId('course_program_id')
                ->nullable()
                ->after('department_id')
                ->constrained('course_programs')
                ->nullOnDelete();

            $table->timestamp('graduated_at')
                ->nullable()
                ->after('status');
        });
    }

    public function down(): void
    {
        Schema::table('organization_members', function (Blueprint $table): void {
            $table->dropConstrainedForeignId('course_program_id');
            $table->dropColumn('graduated_at');
        });
    }
};

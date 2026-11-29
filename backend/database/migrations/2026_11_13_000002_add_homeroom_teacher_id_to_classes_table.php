<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Thêm giáo viên chủ nhiệm cho lớp.
 *
 * Trước đây lớp chỉ có `course_id` (học phần) để gắn giáo viên phụ trách.
 * Nay lớp có giáo viên chủ nhiệm rõ ràng.
 *
 * Ghi chú: các cột `academic_year`, `term`, `capacity` vẫn được giữ lại trong
 * CSDL (nullable) để không phá vỡ dữ liệu cũ — chỉ ngừng sử dụng chúng ở
 * form Thêm/Sửa lớp.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasColumn('classes', 'homeroom_teacher_id')) {
            Schema::table('classes', function (Blueprint $table): void {
                $table->foreignId('homeroom_teacher_id')
                    ->nullable()
                    ->after('name')
                    ->constrained('organization_members')
                    ->nullOnDelete();
            });
        }
    }

    public function down(): void
    {
        if (Schema::hasColumn('classes', 'homeroom_teacher_id')) {
            Schema::table('classes', function (Blueprint $table): void {
                $table->dropForeign(['homeroom_teacher_id']);
                $table->dropColumn('homeroom_teacher_id');
            });
        }
    }
};

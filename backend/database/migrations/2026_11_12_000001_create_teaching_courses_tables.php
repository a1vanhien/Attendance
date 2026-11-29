<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Bảng "Khóa học" do GIẢNG VIÊN quản lý.
 *
 * Phân biệt với `courses` (danh mục môn học của tổ chức) và `classes`
 * (lớp học do tổ chức tạo):
 *
 *   courses         → Môn học / Học phần (catalog của tổ chức)
 *   classes         → Lớp học (tổ chức tạo, chứa sinh viên)
 *   teaching_courses→ Khóa học (GIẢNG VIÊN tạo, gom sinh viên từ NHIỀU lớp)
 *
 * Phiên điểm danh được mở trực tiếp từ khóa học (`teaching_course_id`).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('teaching_courses', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('organization_id')->constrained('organizations')->cascadeOnDelete();
            $table->foreignId('teacher_member_id')->constrained('organization_members')->cascadeOnDelete();
            $table->string('code', 60);
            $table->string('name');
            $table->string('term', 50)->nullable();
            $table->string('academic_year', 50)->nullable();
            $table->string('status', 30)->default('active');
            $table->timestamps();
            $table->softDeletes();

            $table->unique(['organization_id', 'code'], 'teaching_courses_org_code_unique');
            $table->index(['organization_id', 'teacher_member_id'], 'teaching_courses_org_teacher_index');
        });

        Schema::create('teaching_course_members', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('teaching_course_id')->constrained('teaching_courses')->cascadeOnDelete();
            $table->foreignId('member_id')->constrained('organization_members')->cascadeOnDelete();
            // Lớp gốc của sinh viên (một sinh viên có thể nằm ở nhiều lớp).
            $table->foreignId('source_class_id')->nullable()->constrained('classes')->nullOnDelete();
            $table->timestamps();

            $table->unique(
                ['teaching_course_id', 'member_id'],
                'teaching_course_members_course_member_unique'
            );
        });

        Schema::table('attendance_sessions', function (Blueprint $table): void {
            $table->foreignId('teaching_course_id')
                ->nullable()
                ->after('class_id')
                ->constrained('teaching_courses')
                ->nullOnDelete();
        });
    }

    public function down(): void
    {
        Schema::table('attendance_sessions', function (Blueprint $table): void {
            $table->dropConstrainedForeignId('teaching_course_id');
        });

        Schema::dropIfExists('teaching_course_members');
        Schema::dropIfExists('teaching_courses');
    }
};

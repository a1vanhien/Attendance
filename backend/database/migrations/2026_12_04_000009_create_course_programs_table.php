<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Bảng KHÓA (chương trình đào tạo) — tách khỏi "Học phần / Môn học".
 *
 * Mỗi khóa có: tên + ngày bắt đầu + ngày kết thúc.
 * Lớp học thuộc 1 khóa (classes.course_program_id).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('course_programs', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('organization_id')->constrained('organizations')->cascadeOnDelete();
            $table->string('name', 190);
            $table->date('start_date');
            $table->date('end_date');
            $table->boolean('is_active')->default(true);
            $table->timestamps();
            $table->softDeletes();

            $table->unique(
                ['organization_id', 'name', 'start_date'],
                'course_program_org_name_start_uniq'
            );
        });

        // Gắn khóa vào lớp học.
        Schema::table('classes', function (Blueprint $table): void {
            $table->foreignId('course_program_id')
                ->nullable()
                ->after('course_id')
                ->constrained('course_programs')
                ->nullOnDelete();
        });
    }

    public function down(): void
    {
        Schema::table('classes', function (Blueprint $table): void {
            $table->dropConstrainedForeignId('course_program_id');
        });

        Schema::dropIfExists('course_programs');
    }
};

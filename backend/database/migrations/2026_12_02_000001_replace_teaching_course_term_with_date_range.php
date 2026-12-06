<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * GĐ — Khóa học giảng dạy: thay "Học kỳ / Năm học" bằng "Ngày bắt đầu / Ngày kết thúc".
 *
 * Lý do: "Học kỳ" + "Năm học" là 2 chuỗi tự do, mỗi tổ chức ghi theo
 * cách riêng ("Học kỳ 1", "HK1", "1", "2026-2027"...) → không thể lọc /
 * báo cáo theo thời gian. Thay bằng 2 mốc ngày thật:
 *   - `start_date`: ngày bắt đầu khóa học.
 *   - `end_date`  : ngày kết thúc khóa học (nullable = chưa xác định).
 *
 * Cột `term` / `academic_year` bị XOÁ hẳn (không giữ dữ liệu cũ) — dữ liệu
 * hiện có chỉ là seed mẫu, không có giá trị lịch sử cần bảo toàn.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('teaching_courses', function (Blueprint $table): void {
            $table->date('start_date')->nullable()->after('name');
            $table->date('end_date')->nullable()->after('start_date');
        });

        // Xoá 2 cột cũ sau khi đã thêm cột mới.
        Schema::table('teaching_courses', function (Blueprint $table): void {
            $table->dropColumn(['term', 'academic_year']);
        });
    }

    public function down(): void
    {
        Schema::table('teaching_courses', function (Blueprint $table): void {
            $table->string('term', 50)->nullable()->after('name');
            $table->string('academic_year', 50)->nullable()->after('term');
        });

        Schema::table('teaching_courses', function (Blueprint $table): void {
            $table->dropColumn(['start_date', 'end_date']);
        });
    }
};

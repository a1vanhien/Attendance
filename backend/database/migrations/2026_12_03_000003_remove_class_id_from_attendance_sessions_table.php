<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Gỡ liên kết "lớp học" khỏi phiên điểm danh.
 *
 * Trước đây `attendance_sessions.class_id` gắn phiên với một lớp để lấy
 * danh sách sinh viên. Nay danh sách tham gia được CHỌN THỦ CÔNG (popup
 * "Thêm sinh viên"), nên liên kết lớp không còn ý nghĩa:
 *
 *   - Xoá cột `attendance_sessions.class_id` và index `session_org_class_idx`.
 *   - Thống kê "theo lớp" nay nhóm theo LỚP CỦA SINH VIÊN (bảng trung gian
 *     `class_members`) — không phụ thuộc vào phiên.
 *   - Phạm vi duyệt yêu cầu điều chỉnh cũng chuyển sang lớp của sinh viên.
 *
 * Ghi chú: bảng `classes` / `class_members` vẫn giữ nguyên (vẫn dùng cho
 * quản lý lớp, xếp lớp sinh viên, phân công giảng viên).
 */
return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('attendance_sessions')) {
            return;
        }

        Schema::table('attendance_sessions', function (Blueprint $table): void {
            if (Schema::hasIndex('attendance_sessions', 'session_org_class_idx')) {
                $table->dropIndex('session_org_class_idx');
            }

            // Gỡ ràng buộc khoá ngoại trước khi xoá cột (MySQL không cho
            // xoá cột khi còn FK tham chiếu tới nó).
            if (Schema::hasColumn('attendance_sessions', 'class_id')) {
                $table->dropForeign(['class_id']);
            }

            if (Schema::hasColumn('attendance_sessions', 'class_id')) {
                $table->dropColumn('class_id');
            }
        });
    }

    public function down(): void
    {
        if (! Schema::hasTable('attendance_sessions')) {
            return;
        }

        Schema::table('attendance_sessions', function (Blueprint $table): void {
            if (! Schema::hasColumn('attendance_sessions', 'class_id')) {
                $table->foreignId('class_id')
                    ->nullable()
                    ->constrained('classes')
                    ->nullOnDelete()
                    ->after('organization_id');
            }

            if (! Schema::hasIndex('attendance_sessions', 'session_org_class_idx')) {
                $table->index(['organization_id', 'class_id'], 'session_org_class_idx');
            }
        });    }
};

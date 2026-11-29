<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Gỡ trạng thái thành viên `invited`.
 *
 * Chức năng "Lời mời thành viên" đã được xoá khỏi hệ thống — thành viên được
 * tạo trực tiếp từ trang "Tài khoản" với mật khẩu ban đầu là ngày sinh.
 * Các bản ghi cũ đang ở trạng thái `invited` được chuyển sang `active`.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('organization_members')) {
            return;
        }

        DB::table('organization_members')
            ->where('status', 'invited')
            ->update(['status' => 'active']);

        if (DB::getDriverName() !== 'mysql') {
            return;
        }

        // MySQL: thu hẹp enum để không còn giá trị `invited`.
        DB::statement(
            "ALTER TABLE organization_members MODIFY status ENUM('active','suspended','graduated','resigned') DEFAULT 'active'"
        );
    }

    public function down(): void
    {
        if (! Schema::hasTable('organization_members') || DB::getDriverName() !== 'mysql') {
            return;
        }

        DB::statement(
            "ALTER TABLE organization_members MODIFY status ENUM('invited','active','suspended','graduated','resigned') DEFAULT 'active'"
        );
    }
};

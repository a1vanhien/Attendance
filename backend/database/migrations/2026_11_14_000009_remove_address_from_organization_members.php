<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Gỡ bỏ trường "Địa chỉ" khỏi hồ sơ thành viên.
 *
 * LÝ DO: người dùng không cần nhập địa chỉ của thành viên — thông tin này
 * không dùng cho bất kỳ nghiệp vụ nào (điểm danh, phân quyền, báo cáo).
 * Vì vậy xoá hẳn khỏi form, khỏi validation, khỏi model và khỏi CSDL.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('organization_members')) {
            return;
        }

        if (! Schema::hasColumn('organization_members', 'address')) {
            return;
        }

        Schema::table('organization_members', function (Blueprint $table): void {
            $table->dropColumn('address');
        });
    }

    public function down(): void
    {
        if (! Schema::hasTable('organization_members')) {
            return;
        }

        if (Schema::hasColumn('organization_members', 'address')) {
            return;
        }

        Schema::table('organization_members', function (Blueprint $table): void {
            // Khôi phục lại cột đã mã hoá (plaintext tối đa 255 ký tự).
            $table->string('address', 700)->nullable();
        });
    }
};

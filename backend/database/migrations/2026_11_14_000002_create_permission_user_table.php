<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Bảng `permission_user` — quyền gán TRỰC TIẾP cho một tài khoản, không
 * thông qua vai trò.
 *
 * Quyền từ bảng này CỘNG DỒN với quyền lấy từ vai trò. Muốn thu hồi thì bỏ
 * tick trong popup "Phân quyền" của tài khoản.
 *
 * Chỉ chủ tổ chức (`organization.roles.manage`) được gán.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('permission_user', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('user_id')->constrained('users')->cascadeOnDelete();
            $table->foreignId('permission_id')->constrained('permissions')->cascadeOnDelete();
            $table->foreignId('granted_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();

            $table->unique(['user_id', 'permission_id'], 'permission_user_uniq');
            $table->index('permission_id', 'permission_user_perm_idx');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('permission_user');
    }
};

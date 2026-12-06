<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Đánh dấu tài khoản bị quản trị reset 2FA.
 *
 * Khi bị reset, `mfa_secret` bị xoá nhưng hệ thống nhớ lại bằng cột này
 * để biết tài khoản CẦN thiết lập lại ứng dụng xác thực ở lần đăng nhập
 * kế tiếp (thay vì bỏ qua như một tài khoản chưa từng bật 2FA).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('users', function (Blueprint $table) {
            if (! Schema::hasColumn('users', 'mfa_reset_at')) {
                $table->timestamp('mfa_reset_at')->nullable()->after('mfa_enabled_at');
            }
        });
    }

    public function down(): void
    {
        Schema::table('users', function (Blueprint $table) {
            if (Schema::hasColumn('users', 'mfa_reset_at')) {
                $table->dropColumn('mfa_reset_at');
            }
        });
    }
};

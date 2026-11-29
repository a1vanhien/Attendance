<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * GĐ8 — hạng mục 8.5: cấu hình bảo mật theo tổ chức.
 *
 * Các cột được thêm vào bảng `organizations` (cấu hình áp dụng cho toàn bộ
 * thành viên của tổ chức):
 *  - `mfa_required`          : bắt buộc xác thực 2 yếu tố.
 *  - `ip_whitelist`          : danh sách IP/CIDR được phép đăng nhập (JSON).
 *  - `max_login_sessions`    : số phiên đăng nhập đồng thời tối đa.
 *  - `max_failed_logins`     : khóa tài khoản sau N lần đăng nhập sai.
 *  - `lockout_minutes`       : thời gian khóa (phút).
 *
 * Bảng `user_login_attempts` ghi lại lịch sử đăng nhập (thành công / thất bại)
 * để chống brute-force và truy vết.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('organizations', function (Blueprint $table): void {
            $table->boolean('mfa_required')->default(false)->after('logo_path');
            $table->json('ip_whitelist')->nullable()->after('mfa_required');
            $table->unsignedSmallInteger('max_login_sessions')->default(0)->after('ip_whitelist');
            $table->unsignedSmallInteger('max_failed_logins')->default(5)->after('max_login_sessions');
            $table->unsignedSmallInteger('lockout_minutes')->default(15)->after('max_failed_logins');
        });

        Schema::table('users', function (Blueprint $table): void {
            $table->timestamp('locked_until')->nullable()->after('must_change_password');
            $table->unsignedSmallInteger('failed_login_count')->default(0)->after('locked_until');
            $table->timestamp('password_changed_at')->nullable()->after('failed_login_count');
        });

        Schema::create('user_login_attempts', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('organization_id')->nullable()->constrained('organizations')->cascadeOnDelete();
            $table->foreignId('user_id')->nullable()->constrained('users')->cascadeOnDelete();
            $table->string('email', 190);
            $table->string('ip_address', 45)->nullable();
            $table->string('user_agent', 255)->nullable();
            $table->enum('result', ['success', 'failure', 'blocked'])->default('failure');
            $table->string('reason', 120)->nullable();
            $table->timestamp('created_at')->nullable();

            $table->index(['email', 'created_at'], 'login_attempt_email_time_idx');
            $table->index(['organization_id', 'created_at'], 'login_attempt_org_time_idx');
            $table->index(['user_id', 'created_at'], 'login_attempt_user_time_idx');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('user_login_attempts');

        Schema::table('users', function (Blueprint $table): void {
            $table->dropColumn([
                'locked_until',
                'failed_login_count',
                'password_changed_at',
            ]);
        });

        Schema::table('organizations', function (Blueprint $table): void {
            $table->dropColumn([
                'mfa_required',
                'ip_whitelist',
                'max_login_sessions',
                'max_failed_logins',
                'lockout_minutes',
            ]);
        });
    }
};

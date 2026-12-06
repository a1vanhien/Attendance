<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Bỏ cấu hình bảo mật không còn dùng ở bảng `organizations`.
 *
 *  - `ip_whitelist` : danh sách IP/CIDR được phép đăng nhập → đã gỡ.
 *    Việc chặn theo IP gây khó khăn cho người dùng (đổi mạng, di động,
 *    mạng doanh nghiệp) và không còn nhu cầu.
 *  - `mfa_required` : cờ ép tổ chức bắt buộc 2FA → đã gỡ.
 *    Mỗi thành viên TỰ bật 2FA trong trang cá nhân; khi đã bật thì mỗi
 *    lần đăng nhập đều phải nhập mã OTP.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('organizations', function (Blueprint $table): void {
            $columns = [];

            foreach (['ip_whitelist', 'mfa_required'] as $column) {
                if (Schema::hasColumn('organizations', $column)) {
                    $columns[] = $column;
                }
            }

            if ($columns !== []) {
                $table->dropColumn($columns);
            }
        });
    }

    public function down(): void
    {
        Schema::table('organizations', function (Blueprint $table): void {
            if (! Schema::hasColumn('organizations', 'mfa_required')) {
                $table->boolean('mfa_required')->default(false)->after('logo_path');
            }

            if (! Schema::hasColumn('organizations', 'ip_whitelist')) {
                $table->json('ip_whitelist')->nullable()->after('mfa_required');
            }
        });
    }
};

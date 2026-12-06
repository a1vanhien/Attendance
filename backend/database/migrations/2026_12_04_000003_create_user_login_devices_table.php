<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Theo dõi phiên đăng nhập theo TỪNG THIẾT BỊ.
 *
 * Mục đích chống gian lận: cùng một tài khoản đăng nhập ở nhiều nơi
 * (ví dụ đưa điện thoại cho bạn khác chấm điểm danh) sẽ bị phát hiện và
 * đẩy ra khỏi hệ thống khi chính sách của tổ chức bật.
 *
 * Mỗi thiết bị được nhận diện bằng cặp:
 *  - `device_hash` : hash của fingerprint trình duyệt (ổn định theo máy).
 *  - `device_id`   : cookie do server cấp (thay đổi khi xoá cookie).
 *
 * Cột `last_used_at` cho phép tìm thiết bị "cũ" và dọn dẹp.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('user_login_devices', function (Blueprint $table) {
            $table->id();

            $table->foreignId('user_id')
                ->constrained('users')
                ->cascadeOnDelete();

            $table->foreignId('organization_id')
                ->nullable()
                ->constrained('organizations')
                ->cascadeOnDelete();

            // Hash fingerprint trình duyệt — ổn định theo thiết bị.
            $table->string('device_hash', 64);

            // Cookie thiết bị do server cấp — mất khi người dùng xoá cookie.
            $table->string('device_id', 64);

            // Thông tin hiển thị cho quản trị: "iPhone 15 · Chrome".
            $table->string('device_name', 191)->nullable();
            $table->string('platform', 100)->nullable();
            $table->string('ip_address', 45)->nullable();
            $table->string('user_agent', 500)->nullable();

            $table->timestamp('first_used_at')->nullable();
            $table->timestamp('last_used_at')->nullable();

            $table->timestamps();

            $table->unique(['user_id', 'device_id']);
            $table->index(['user_id', 'last_used_at']);
            $table->index(['organization_id', 'last_used_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('user_login_devices');
    }
};

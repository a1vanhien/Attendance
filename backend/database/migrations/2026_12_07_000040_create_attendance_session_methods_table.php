<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * C-04 — Tạo bảng junction `attendance_session_methods`.
 *
 * Lý do: `attendance_sessions.allowed_methods` lưu CSV ("face,gps,manual") →
 * vi phạm 1NF (multi-valued attribute trong 1 cột). Bảng mới lưu mỗi
 * phương thức ở 1 dòng, có UK chống trùng.
 *
 * Migration này CHỈ TẠO BẢNG — chưa đụng dữ liệu cũ.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('attendance_session_methods', function (Blueprint $table): void {
            $table->id();
            $table->unsignedBigInteger('attendance_session_id');
            $table->enum('method', ['qr', 'face', 'gps', 'manual']);

            $table->timestamps();

            $table->unique(
                ['attendance_session_id', 'method'],
                'session_method_uniq'
            );
            $table->index('method', 'session_method_method_idx');

            $table->foreign('attendance_session_id', 'session_method_session_fk')
                ->references('id')
                ->on('attendance_sessions')
                ->cascadeOnDelete();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('attendance_session_methods');
    }
};

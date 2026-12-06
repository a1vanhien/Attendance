<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Thêm cột `preview_path` cho bảng `face_templates`.
 *
 * Lưu đường dẫn (trên disk `local`) tới ẢNH KHUÔN MẶT ĐÃ CẮT CHUẨN ArcFace.
 * Giảng viên xác minh cần nhìn thấy đúng khuôn mặt mà hệ thống đã sinh
 * embedding — ảnh chụp thô từ camera (toàn khung hình) không đủ rõ.
 *
 * Ảnh nằm trên disk private, chỉ xem được qua route có kiểm tra quyền.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('face_templates')) {
            return;
        }

        if (! Schema::hasColumn('face_templates', 'preview_path')) {
            Schema::table('face_templates', function (Blueprint $table): void {
                $table->string('preview_path')->nullable()->after('image_ref');
            });
        }
    }

    public function down(): void
    {
        if (! Schema::hasTable('face_templates')) {
            return;
        }

        if (Schema::hasColumn('face_templates', 'preview_path')) {
            Schema::table('face_templates', function (Blueprint $table): void {
                $table->dropColumn('preview_path');
            });
        }
    }
};

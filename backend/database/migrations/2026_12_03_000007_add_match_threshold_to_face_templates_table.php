<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Thêm cột `match_threshold` cho bảng `face_templates`.
 *
 * Mỗi người có độ tương đồng nội bộ khác nhau: khuôn mặt "rõ nét, đặc
 * trưng" sẽ khớp ở mức 0.75+, còn khuôn mặt "ít đặc trưng, dễ nhầm" chỉ
 * khớp ở mức 0.58 dù vẫn ĐÚNG người.
 *
 * Một ngưỡng dùng chung cho tất cả (0.55) là điểm yếu:
 *  - Ngưỡng quá thấp  → chấp nhận nhầm người (FAR cao).
 *  - Ngưỡng quá cao   → từ chối người thật (FRR cao), đặc biệt với người có
 *    khuôn mặt "khó".
 *
 * Vì vậy ta tính **ngưỡng cá nhân** cho từng thành viên từ độ tương đồng
 * nội bộ giữa các mẫu ảnh họ đã đăng ký, rồi lưu vào cột này.
 *
 * Cột nullable: template cũ (đăng ký trước khi có tính năng này) chưa có
 * giá trị → hệ thống fallback về `ai_service.default_threshold`.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('face_templates')) {
            return;
        }

        if (! Schema::hasColumn('face_templates', 'match_threshold')) {
            Schema::table('face_templates', function (Blueprint $table): void {
                $table->decimal('match_threshold', 5, 4)
                    ->nullable()
                    ->after('quality_score');
            });
        }
    }

    public function down(): void
    {
        if (! Schema::hasTable('face_templates')) {
            return;
        }

        if (Schema::hasColumn('face_templates', 'match_threshold')) {
            Schema::table('face_templates', function (Blueprint $table): void {
                $table->dropColumn('match_threshold');
            });
        }
    }
};

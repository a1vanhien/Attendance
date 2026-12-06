<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Bảng "yêu cầu giảng viên xác nhận" cho các trường hợp điểm danh không tự động đạt:
 *
 *  - Vị trí GPS không chính xác / ngoài vùng điểm danh (thành viên đồng ý điểm danh).
 *  - Khuôn mặt không khớp quá N lần (thành viên đồng ý gửi yêu cầu).
 *
 * Giảng viên xem được ảnh chụp khuôn mặt và 2 điểm vị trí (vị trí thành viên
 * + tâm vùng điểm danh) để xác nhận thủ công.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('check_in_reviews', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('organization_id')->constrained('organizations')->cascadeOnDelete();
            $table->foreignId('session_id')->constrained('attendance_sessions')->cascadeOnDelete();
            $table->foreignId('member_id')->constrained('organization_members')->cascadeOnDelete();
            $table->foreignId('record_id')->nullable()->constrained('attendance_records')->nullOnDelete();

            // 'gps' | 'face'
            $table->string('reason_type', 20);

            // 'pending' | 'approved' | 'rejected'
            $table->string('status', 20)->default('pending');

            // Trạng thái GPS: 'low_accuracy' | 'out_of_range' | 'mocked'
            $table->string('gps_code', 40)->nullable();
            $table->decimal('latitude', 10, 7)->nullable();
            $table->decimal('longitude', 10, 7)->nullable();
            $table->integer('accuracy_m')->nullable();
            $table->integer('distance_m')->nullable();

            // Ảnh khuôn mặt chụp được (base64) lưu trên disk private.
            $table->string('face_image_path')->nullable();
            $table->decimal('face_similarity', 5, 4)->nullable();
            $table->unsignedSmallInteger('face_attempts')->nullable();

            $table->text('note')->nullable();
            $table->foreignId('reviewed_by')->nullable()->constrained('users')->nullOnDelete();
            $table->text('review_note')->nullable();
            $table->timestamp('reviewed_at')->nullable();
            $table->timestamps();
            $table->softDeletes();

            $table->index(['organization_id', 'status'], 'review_org_status_idx');
            $table->index(['organization_id', 'session_id'], 'review_org_session_idx');
            $table->index(['organization_id', 'member_id', 'session_id'], 'review_org_member_session_idx');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('check_in_reviews');
    }
};

<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Quy trình DUYỆT KHUÔN MẶT (2 bước).
 *
 * Thêm cột trạng thái duyệt vào `face_templates`:
 *
 *   - `approval_status` :
 *       `none`     : chưa duyệt (đăng ký mới / đã bị thu hồi).
 *       `auto`     : hệ thống đã tự duyệt — dùng để điểm danh được ngay
 *                     (chỉ khi tổ chức bật chế độ "tự động duyệt").
 *       `pending`  : đã qua bước tự động, CHỜ giảng viên xác minh (bước 2).
 *       `approved` : đã được giảng viên xác minh — dùng để điểm danh.
 *       `rejected` : giảng viên từ chối — không dùng để điểm danh.
 *
 *   - `approved_by` / `approved_at` : người xác minh & thời điểm.
 *   - `auto_quality_score` : điểm chất lượng mà bước tự động dùng để quyết định.
 *
 * Bảng `face_approvals` lưu LỊCH SỬ mọi lần duyệt / từ chối / thu hồi.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('face_templates')) {
            return;
        }

        Schema::table('face_templates', function (Blueprint $table): void {
            if (! Schema::hasColumn('face_templates', 'approval_status')) {
                $table->string('approval_status', 20)->default('none')->after('is_active');
            }

            if (! Schema::hasColumn('face_templates', 'approved_by')) {
                $table->unsignedBigInteger('approved_by')->nullable()->after('approval_status');
            }

            if (! Schema::hasColumn('face_templates', 'approved_at')) {
                $table->timestamp('approved_at')->nullable()->after('approved_by');
            }

            if (! Schema::hasColumn('face_templates', 'auto_quality_score')) {
                $table->decimal('auto_quality_score', 5, 4)->nullable()->after('approved_at');
            }
        });

        if (! Schema::hasTable('face_approvals')) {
            Schema::create('face_approvals', function (Blueprint $table): void {
                $table->id();
                $table->foreignId('organization_id')->constrained('organizations')->cascadeOnDelete();
                $table->foreignId('member_id')->constrained('organization_members')->cascadeOnDelete();
                $table->foreignId('face_template_id')->nullable()->constrained('face_templates')->nullOnDelete();

                // `auto` | `manual` | `revoke`
                $table->string('action', 20);

                // `approved` | `rejected` | `revoked`
                $table->string('result', 20)->default('approved');

                // Người thực hiện (`null` = hệ thống tự động).
                $table->unsignedBigInteger('actor_id')->nullable();
                $table->string('actor_type', 20)->default('system');

                $table->string('reason', 255)->nullable();
                $table->decimal('quality_score', 5, 4)->nullable();
                $table->json('metadata_json')->nullable();
                $table->timestamps();
                $table->softDeletes();

                $table->index(['organization_id', 'member_id'], 'face_appr_org_member_idx');
                $table->index(['organization_id', 'result'], 'face_appr_org_result_idx');
                $table->index(['organization_id', 'created_at'], 'face_appr_org_time_idx');
            });
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('face_approvals');

        if (Schema::hasTable('face_templates')) {
            Schema::table('face_templates', function (Blueprint $table): void {
                foreach (['auto_quality_score', 'approved_at', 'approved_by', 'approval_status'] as $column) {
                    if (Schema::hasColumn('face_templates', $column)) {
                        $table->dropColumn($column);
                    }
                }
            });
        }
    }
};

<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * GĐ6 — Cổng thành viên & yêu cầu điều chỉnh.
 *
 * 1. `member_invitations`: lời mời để thành viên tự đặt mật khẩu / đăng ký
 *    tài khoản đăng nhập cổng thành viên (mã mời ngắn, hạn sử dụng).
 * 2. Bổ sung `organization_id` cho `adjustment_attachments` — model kế thờa
 *    `BaseTenantModel` nên áp dụng global scope cô lập tenant theo cột này;
 *    thiếu cột sẽ khiến mọi truy vấn bằng chứng sinh lỗi SQL.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('member_invitations')) {
            Schema::create('member_invitations', function (Blueprint $table): void {
                $table->id();
                $table->foreignId('organization_id')->constrained('organizations')->cascadeOnDelete();
                $table->foreignId('member_id')->constrained('organization_members')->cascadeOnDelete();
                $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
                $table->string('code', 24)->unique();
                $table->string('email', 190)->nullable();
                $table->enum('status', ['pending', 'accepted', 'revoked', 'expired'])->default('pending');
                $table->timestamp('expires_at')->nullable();
                $table->timestamp('accepted_at')->nullable();
                $table->string('accepted_ip', 45)->nullable();
                $table->timestamps();
                $table->softDeletes();

                $table->index(['organization_id', 'status'], 'invite_org_status_idx');
                $table->index(['organization_id', 'member_id'], 'invite_org_member_idx');
            });
        }

        if (Schema::hasTable('adjustment_attachments') && ! Schema::hasColumn('adjustment_attachments', 'original_name')) {
            Schema::table('adjustment_attachments', function (Blueprint $table): void {
                // Tên tệp gốc do người dùng tải lên — hỗ trợ hiển thị lại
                // cho người duyệt mà không phải tải tệp xuống.
                $table->string('original_name', 190)->nullable()->after('path');
            });
        }

        if (Schema::hasTable('adjustment_requests') && ! Schema::hasColumn('adjustment_requests', 'current_status')) {
            Schema::table('adjustment_requests', function (Blueprint $table): void {
                // Trạng thái điểm danh hiện tại tại thời điểm gửi yêu cầu — giúp
                // người duyệt thấy ngay sự khác biệt so với trạng thái đề xuất.
                $table->string('current_status', 20)->nullable()->after('requested_status');
            });
        }

        if (Schema::hasTable('adjustment_attachments') && ! Schema::hasColumn('adjustment_attachments', 'organization_id')) {
            Schema::table('adjustment_attachments', function (Blueprint $table): void {
                $table->foreignId('organization_id')->nullable()->after('id')->constrained('organizations')->cascadeOnDelete();
            });

            // Gán lại tổ chức cho các bằng chứng đã tồn tại theo yêu cầu gốc.
            DB::table('adjustment_attachments')
                ->orderBy('id')
                ->each(function (object $attachment): void {
                    $organizationId = DB::table('adjustment_requests')
                        ->where('id', $attachment->adjustment_request_id)
                        ->value('organization_id');

                    if ($organizationId !== null) {
                        DB::table('adjustment_attachments')
                            ->where('id', $attachment->id)
                            ->update(['organization_id' => $organizationId]);
                    }
                });
        }

        if (Schema::hasTable('adjustment_attachments')) {
            Schema::table('adjustment_attachments', function (Blueprint $table): void {
                $table->index(['organization_id', 'adjustment_request_id'], 'adj_attach_org_request_idx');
            });
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('member_invitations');
    }
};

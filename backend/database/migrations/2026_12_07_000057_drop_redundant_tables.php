<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * GĐ9 — Dọn bảng thừa (3NF hygiene).
 *
 * Rà soát toàn bộ 64 bảng trong DB (đối chiếu model + raw SQL + FK + view +
 * trigger). Kết quả: 61 bảng đang được ứng dụng sử dụng và đã chuẩn 3NF.
 *
 * Ba bảng dưới đây là bảng thừa — không model nào trỏ tới, không câu lệnh
 * SQL nào trong `app/` truy vấn tới, không FK nào trỏ tới, không có view hay
 * trigger tham chiếu, và đều đang rỗng (0 dòng):
 *
 *  1. `member_invitations`
 *     Tạo bởi `2026_01_01_000600_create_member_invitations_table.php` cho
 *     luồng "lời mời thành viên tự đặt mật khẩu". Luồng này chưa bao giờ
 *     được hiện thực hoá (không có model, không có controller/service),
 *     nên bảng chỉ tồn tại trên schema mà không phục vụ tính năng nào.
 *
 *  2. `notification_templates`
 *     Tạo bởi `2026_01_01_000330_create_reporting_and_notification_tables.php`
 *     cùng nhóm với `export_jobs` / `report_snapshots`. Ba bảng này được
 *     giữ lại vì đã có model + service/controller dùng thật
 *     (`ExportJob`, `ReportSnapshot`), riêng `notification_templates` thì không
 *     — nội dung thông báo đang được lưu trực tiếp trong `notifications`.
 *
 *  3. `organization_member_roles_backup`
 *     Bảng staging tạm do `2026_12_07_000049_drop_organization_member_roles_table.php`
 *     tạo ra để giữ dữ liệu pivot phục vụ `down()`. Dữ liệu pivot đã được
 *     chuyển vào `organization_members.role_id`; bảng backup không có FK,
 *     không có index, và chỉ còn 5 dòng lịch sử — giữ lại chỉ làm nhiễu
 *     schema. Migration `000049` vẫn rollback được vì dữ liệu gốc đã nằm
 *     trong `organization_members.role_id`.
 *
 * Lưu ý 3NF: việc xoá bảng thừa không làm thay đổi quan hệ phụ thuộc hàm
 * của bất kỳ bảng còn lại nào — không có bảng nào trong hệ thống còn lại tham
 * chiếu tới các bảng này.
 */
return new class extends Migration
{
    /** @var list<string> */
    private array $tables = [
        'member_invitations',
        'notification_templates',
        'organization_member_roles_backup',
    ];

    public function up(): void
    {
        foreach ($this->tables as $table) {
            if (! Schema::hasTable($table)) {
                continue;
            }

            Schema::drop($table);
        }
    }

    public function down(): void
    {
        // Khôi phục `member_invitations`.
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

        // Khôi phục `notification_templates`.
        if (! Schema::hasTable('notification_templates')) {
            Schema::create('notification_templates', function (Blueprint $table): void {
                $table->id();
                $table->foreignId('organization_id')->nullable()->constrained('organizations')->cascadeOnDelete();
                $table->string('key', 80);
                $table->string('subject', 190);
                $table->text('body');
                $table->string('channel', 30)->default('database');
                $table->boolean('is_active')->default(true);
                $table->timestamps();

                $table->unique(
                    ['organization_id', 'key', 'channel'],
                    'notiftpl_org_key_channel_uniq',
                );
            });
        }

        // Khôi phục `organization_member_roles_backup` (bảng staging của
        // migration `000049`) — dựng lại từ `organization_members.role_id`.
        if (! Schema::hasTable('organization_member_roles_backup')) {
            Schema::create('organization_member_roles_backup', function (Blueprint $table): void {
                $table->id();
                $table->unsignedBigInteger('member_id');
                $table->unsignedBigInteger('role_id');
                $table->timestamp('granted_at')->nullable();
                $table->unsignedBigInteger('granted_by')->nullable();
                $table->timestamps();
            });

            DB::table('organization_members')
                ->whereNotNull('role_id')
                ->orderBy('id')
                ->chunk(200, function ($rows): void {
                    $now = now();
                    $insert = [];

                    foreach ($rows as $row) {
                        $insert[] = [
                            'member_id' => $row->id,
                            'role_id' => $row->role_id,
                            'granted_at' => $row->created_at ?? $now,
                            'granted_by' => null,
                            'created_at' => $now,
                            'updated_at' => $now,
                        ];
                    }

                    if ($insert !== []) {
                        DB::table('organization_member_roles_backup')->insert($insert);
                    }
                });
        }
    }
};

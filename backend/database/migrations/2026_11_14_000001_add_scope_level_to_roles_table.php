<?php

use App\Support\PermissionCatalog;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Mở rộng bảng `roles` cho phân quyền tùy chỉnh:
 *
 *  - `scope_level`      : phạm vi dữ liệu của vai trò (organization / department /
 *                          class / self). Quyết định "được thấy dữ liệu nào" —
 *                          permission chỉ trả lời "được làm gì".
 *  - `based_on_slug`    : slug của vai trò hệ thống làm khuôn mẫu khi tạo
 *                          vai trò tùy chỉnh (VD: kế thừa từ `dept-head`).
 *  - `permissions_modified_at` / `permissions_modified_by` : lần sửa quyền gần
 *                          nhất — dùng để đánh dấu "Đã tùy chỉnh" và hỗ trợ
 *                          khôi phục mặc định.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('roles', function (Blueprint $table): void {
            // Nullable + không default: phạm vi được suy ra từ catalog khi
            // role chưa được đặt tường minh (xem RoleScopeResolver).
            $table->string('scope_level', 20)->nullable()->after('hierarchy_level');
            $table->string('based_on_slug', 100)->nullable()->after('scope_level');
            $table->timestamp('permissions_modified_at')->nullable()->after('based_on_slug');
            $table->foreignId('permissions_modified_by')
                ->nullable()
                ->after('permissions_modified_at')
                ->constrained('users')
                ->nullOnDelete();
        });

        // Backfill: gán phạm vi mặc định cho các vai trò hệ thống đã tồn tại.
        foreach (PermissionCatalog::ORGANIZATION_ROLES as $slug => $definition) {
            DB::table('roles')
                ->where('slug', $slug)
                ->whereNull('scope_level')
                ->update(['scope_level' => $definition['scope']]);
        }
    }

    public function down(): void
    {
        Schema::table('roles', function (Blueprint $table): void {
            $table->dropForeign(['permissions_modified_by']);
            $table->dropColumn([
                'scope_level',
                'based_on_slug',
                'permissions_modified_at',
                'permissions_modified_by',
            ]);
        });
    }
};

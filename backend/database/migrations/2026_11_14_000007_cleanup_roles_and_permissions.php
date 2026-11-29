<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * DỌN SẠCH DB — gỡ toàn bộ hệ thống phân quyền tùy chỉnh.
 *
 * 1. Xoá bảng `permission_user` (quyền riêng cho tài khoản).
 * 2. Chuyển người dùng khỏi vai trò bị gỡ (`org-admin`, `hr-staff`, `staff`)
 *    và vai trò tùy chỉnh (`is_system = 0`) sang vai trò hệ thống còn lại.
 * 3. Xoá các vai trò đó.
 * 4. Xoá 2 quyền `organization.roles.*` (không còn màn hình phân quyền).
 * 5. Dọn dòng trùng để mỗi tài khoản / thành viên có đúng 1 vai trò.
 */
return new class extends Migration
{
    /** Vai trò bị gỡ → vai trò đích. */
    protected const REASSIGN = [
        'org-admin' => 'org-owner',
        'hr-staff' => 'org-owner',
        'staff' => 'instructor',
    ];

    public function up(): void
    {
        // 1. Quyền riêng cho tài khoản.
        Schema::dropIfExists('permission_user');

        // 2. Chuyển người dùng sang vai trò hệ thống còn lại.
        $roles = DB::table('roles')->get(['id', 'organization_id', 'slug', 'scope_level', 'is_system']);
        $byId = $roles->keyBy('id');

        $targetByOrg = [];
        foreach ($roles as $role) {
            if ($role->organization_id === null) {
                continue;
            }

            if (in_array($role->slug, array_keys(self::REASSIGN), true) || ! $role->is_system) {
                continue;
            }

            $targetByOrg[$role->organization_id][$role->slug] = $role->id;
        }

        $obsolete = $roles->filter(fn ($role): bool => $role->organization_id !== null
            && (in_array($role->slug, array_keys(self::REASSIGN), true) || ! $role->is_system));

        foreach ($obsolete as $role) {
            $targetSlug = self::REASSIGN[$role->slug] ?? null;

            // Vai trò tùy chỉnh có phạm vi rộng (`organization`) → chủ tổ chức.
            if ($targetSlug === null && $role->scope_level === 'organization') {
                $targetSlug = 'org-owner';
            }

            $targetSlug ??= 'instructor';
            $targetId = $targetByOrg[$role->organization_id][$targetSlug] ?? null;

            if (! $targetId) {
                continue;
            }

            // user_roles: xoá dòng cũ rồi gán dòng mới (giữ đúng 1 vai trò).
            foreach (DB::table('user_roles')->where('role_id', $role->id)->get(['id', 'user_id']) as $row) {
                DB::table('user_roles')->where('id', $row->id)->delete();

                $exists = DB::table('user_roles')->where('user_id', $row->user_id)->exists();

                if (! $exists) {
                    DB::table('user_roles')->insert([
                        'user_id' => $row->user_id,
                        'role_id' => $targetId,
                        'granted_at' => now(),
                        'created_at' => now(),
                        'updated_at' => now(),
                    ]);
                }
            }

            // organization_member_roles.
            foreach (DB::table('organization_member_roles')->where('role_id', $role->id)->get(['id', 'member_id']) as $row) {
                DB::table('organization_member_roles')->where('id', $row->id)->delete();

                $exists = DB::table('organization_member_roles')->where('member_id', $row->member_id)->exists();

                if (! $exists) {
                    DB::table('organization_member_roles')->insert([
                        'member_id' => $row->member_id,
                        'role_id' => $targetId,
                        'granted_at' => now(),
                        'created_at' => now(),
                        'updated_at' => now(),
                    ]);
                }
            }
        }

        // 3. Xoá vai trò không còn hợp lệ.
        foreach ($obsolete as $role) {
            DB::table('role_permission')->where('role_id', $role->id)->delete();
            DB::table('user_roles')->where('role_id', $role->id)->delete();
            DB::table('organization_member_roles')->where('role_id', $role->id)->delete();
            DB::table('roles')->where('id', $role->id)->delete();
        }

        // 4. Xoá quyền không còn màn hình.
        $obsoletePermissions = DB::table('permissions')
            ->whereIn('name', ['organization.roles.view', 'organization.roles.manage'])
            ->pluck('id');

        if ($obsoletePermissions->isNotEmpty()) {
            DB::table('role_permission')->whereIn('permission_id', $obsoletePermissions)->delete();
            DB::table('permissions')->whereIn('id', $obsoletePermissions)->delete();
        }

        // 5. Dọn dòng trùng — mỗi bên đúng 1 vai trò.
        $dupeMembers = DB::table('organization_member_roles')
            ->select('member_id')
            ->groupBy('member_id')
            ->havingRaw('count(*) > 1')
            ->pluck('member_id');

        foreach ($dupeMembers as $memberId) {
            $keep = DB::table('organization_member_roles')
                ->where('member_id', $memberId)
                ->orderByDesc('id')
                ->value('id');

            DB::table('organization_member_roles')
                ->where('member_id', $memberId)
                ->where('id', '!=', $keep)
                ->delete();
        }

        $dupeUsers = DB::table('user_roles')
            ->select('user_id')
            ->groupBy('user_id')
            ->havingRaw('count(*) > 1')
            ->pluck('user_id');

        foreach ($dupeUsers as $userId) {
            $keep = DB::table('user_roles')
                ->where('user_id', $userId)
                ->orderByDesc('id')
                ->value('id');

            DB::table('user_roles')
                ->where('user_id', $userId)
                ->where('id', '!=', $keep)
                ->delete();
        }
    }

    public function down(): void
    {
        // Bảng `permission_user` được tạo lại rỗng (không khôi phục dữ liệu).
        if (! Schema::hasTable('permission_user')) {
            Schema::create('permission_user', function ($table): void {
                $table->id();
                $table->foreignId('user_id')->constrained('users')->cascadeOnDelete();
                $table->foreignId('permission_id')->constrained('permissions')->cascadeOnDelete();
                $table->timestamps();

                $table->unique(['user_id', 'permission_id'], 'perm_user_uniq');
            });
        }
    }
};

<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * Gán vai trò cho mọi thành viên / tài khoản dựa trên `member_type` cũ.
 *
 * Ánh xạ `member_type` → vai trò:
 *   - `student`, `trainee`   → `student`    (Sinh viên)
 *   - `lecturer`, `employee` → `instructor` (Giảng viên)
 *   - `manager`              → `dept-head`  (Trưởng khoa)
 *   - `other`                → `student`
 *
 * Quy tắc: **mỗi tài khoản / thành viên chỉ có đúng 1 vai trò** — vai trò cũ
 * bị xoá, vai trò mới được gán. Chủ tổ chức (`org-owner`) được giữ nguyên
 * (không bị hạ cấp dù `member_type` là `student`).
 */
return new class extends Migration
{
    /** @var array<string, string> */
    protected const TYPE_TO_ROLE = [
        'student' => 'student',
        'trainee' => 'student',
        'lecturer' => 'instructor',
        'employee' => 'instructor',
        'manager' => 'dept-head',
        'other' => 'student',
    ];

    public function up(): void
    {
        // Vai trò hệ thống theo tổ chức: [org_id][slug] = role_id
        $roleIds = [];
        foreach (DB::table('roles')->whereIn('slug', ['org-owner', 'dept-head', 'instructor', 'student'])
            ->whereNotNull('organization_id')
            ->get(['id', 'organization_id', 'slug']) as $role) {
            $roleIds[$role->organization_id][$role->slug] = $role->id;
        }

        // Vai trò hiện tại của từng user (để giữ chủ tổ chức).
        $currentUserRole = [];
        foreach (DB::table('user_roles')->join('roles', 'roles.id', '=', 'user_roles.role_id')
            ->get(['user_roles.user_id', 'roles.slug']) as $row) {
            $currentUserRole[$row->user_id] ??= $row->slug;
        }

        $members = DB::table('organization_members')->orderBy('id')->get();

        foreach ($members as $member) {
            $orgRoles = $roleIds[$member->organization_id] ?? null;

            if (! $orgRoles) {
                continue;
            }

            $slug = self::TYPE_TO_ROLE[$member->member_type ?? 'student'] ?? 'student';

            // Chủ tổ chức luôn giữ role `org-owner`.
            if (($currentUserRole[$member->user_id] ?? null) === 'org-owner') {
                $slug = 'org-owner';
            }

            $roleId = $orgRoles[$slug] ?? null;

            if (! $roleId) {
                continue;
            }

            // Thành viên: đúng 1 vai trò.
            DB::table('organization_member_roles')->where('member_id', $member->id)->delete();
            DB::table('organization_member_roles')->insert([
                'member_id' => $member->id,
                'role_id' => $roleId,
                'granted_at' => now(),
                'created_at' => now(),
                'updated_at' => now(),
            ]);

            // Tài khoản: đúng 1 vai trò (trừ super-admin nền tảng).
            $existing = DB::table('user_roles')->where('user_id', $member->user_id)->get();

            foreach ($existing as $row) {
                if ($row->role_id === $roleId) {
                    continue;
                }

                $isPlatform = DB::table('roles')->where('id', $row->role_id)->value('organization_id') === null;

                if ($isPlatform) {
                    // Role nền tảng (super-admin) được giữ lại.
                    continue;
                }

                DB::table('user_roles')->where('id', $row->id)->delete();
            }

            if (! DB::table('user_roles')->where('user_id', $member->user_id)->exists()) {
                DB::table('user_roles')->insert([
                    'user_id' => $member->user_id,
                    'role_id' => $roleId,
                    'granted_at' => now(),
                    'created_at' => now(),
                    'updated_at' => now(),
                ]);
            }
        }

        // Tài khoản thuộc tổ chức nhưng không có hồ sơ thành viên → chủ tổ chức.
        $memberUserIds = DB::table('organization_members')->pluck('user_id')->flip();

        foreach (DB::table('users')->whereNotNull('organization_id')->get(['id', 'organization_id']) as $user) {
            if ($memberUserIds->has($user->id)) {
                continue;
            }

            if (DB::table('user_roles')->where('user_id', $user->id)->exists()) {
                continue;
            }

            $roleId = $roleIds[$user->organization_id]['org-owner'] ?? null;

            if (! $roleId) {
                continue;
            }

            DB::table('user_roles')->insert([
                'user_id' => $user->id,
                'role_id' => $roleId,
                'granted_at' => now(),
                'created_at' => now(),
                'updated_at' => now(),
            ]);
        }
    }

    public function down(): void
    {
        // Vai trò đã được gán vĩnh viễn — không khôi phục lại.
    }
};

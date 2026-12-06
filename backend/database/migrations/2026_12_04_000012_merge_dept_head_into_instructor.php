<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * GỘP VÀI TRÒ "TRƯỞNG ĐƠN VỊ" VÀO "GIẢNG VIÊN" + LÀM GỌN TÊN VAI TRÒ.
 *
 * 1. XOÁ vai trò `dept-head` (Trưởng đơn vị / Trưởng khoa / Trưởng khối):
 *    - Chuyển toàn bộ thành viên đang giữ vai trò này sang `instructor`.
 *    - Gỡ chức "trưởng đơn vị" (`departments.leader_member_id`).
 *    - Gỡ liên kết vai trò trong `organization_member_roles` + `user_roles`.
 *    - Xoá quyền gắn với vai trò (`role_permission`).
 *    - Xoá vai trò khỏi bảng `roles`.
 * 2. ĐỔI TÊN vai trò theo loại tổ chức (đại học):
 *    - `student` : "Sinh viên / Học viên" → "Sinh viên"
 *    - `instructor` : "Giáo viên" → "Giảng viên"
 *
 * LƯU Ý: `PermissionCatalog::roleNameFor()` sinh tên theo `VerticalProfile`
 * (`studentLabel` / `teacherLabel`) — tên trong DB chỉ là giá trị MẶC ĐỊNH
 * được ghi lúc tạo vai trò, nên cần đồng bộ lại cho khớp.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('roles')) {
            return;
        }

        $this->mergeDeptHeadIntoInstructor();
        $this->renameRoles();
    }

    public function down(): void
    {
        // Không khôi phục lại vai trò `dept-head` — dữ liệu thành viên đã
        // chuyển sang `instructor` (không thể suy ra ai là trưởng đơn vị).
        // Chỉ khôi phục tên vai trò.
        $this->renameRoles(backwards: true);
    }

    /**
     * Chuyển thành viên từ `dept-head` sang `instructor`, rồi xoá vai trò.
     */
    protected function mergeDeptHeadIntoInstructor(): void
    {
        $deptHeads = DB::table('roles')
            ->where('slug', 'dept-head')
            ->get(['id', 'organization_id']);

        foreach ($deptHeads as $deptHead) {
            $instructor = DB::table('roles')
                ->where('organization_id', $deptHead->organization_id)
                ->where('slug', 'instructor')
                ->first(['id']);

            // Không có vai trò `instructor` → bỏ qua (không có nơi để chuyển).
            if ($instructor === null) {
                continue;
            }

            $memberIds = DB::table('organization_members')
                ->where('role_id', $deptHead->id)
                ->pluck('id');

            // 1. Chuyển hồ sơ thành viên sang vai trò `instructor`.
            DB::table('organization_members')
                ->where('role_id', $deptHead->id)
                ->update(['role_id' => $instructor->id]);

            // 2. Gỡ chức trưởng đơn vị (khoa) — không còn vai trò tương ứng.
            if (Schema::hasColumn('departments', 'leader_member_id')) {
                DB::table('departments')
                    ->whereIn('leader_member_id', $memberIds)
                    ->update(['leader_member_id' => null]);
            }

            // 3. Đồng bộ bảng trung gian vai trò của thành viên.
            if (Schema::hasTable('organization_member_roles')) {
                DB::table('organization_member_roles')
                    ->where('role_id', $deptHead->id)
                    ->update(['role_id' => $instructor->id]);
            }

            // 4. Đồng bộ vai trò của tài khoản đăng nhập.
            if (Schema::hasTable('user_roles')) {
                $userIds = DB::table('organization_members')
                    ->whereIn('id', $memberIds)
                    ->pluck('user_id');

                DB::table('user_roles')
                    ->where('role_id', $deptHead->id)
                    ->whereIn('user_id', $userIds)
                    ->update(['role_id' => $instructor->id]);

                // Xoá các bản ghi trùng (tài khoản đã có `instructor`).
                DB::table('user_roles')
                    ->where('role_id', $deptHead->id)
                    ->delete();
            }

            // 5. Xoá quyền gắn với vai trò + vai trò.
            if (Schema::hasTable('role_permission')) {
                DB::table('role_permission')->where('role_id', $deptHead->id)->delete();
            }

            DB::table('roles')->where('id', $deptHead->id)->delete();
        }
    }

    /**
     * Đổi tên vai trò cho khớp với nhãn theo loại tổ chức.
     */
    protected function renameRoles(bool $backwards = false): void
    {
        $names = $backwards
            ? ['student' => 'Sinh viên / Học viên', 'instructor' => 'Giáo viên']
            : ['student' => 'Sinh viên', 'instructor' => 'Giảng viên'];

        foreach ($names as $slug => $name) {
            DB::table('roles')
                ->where('slug', $slug)
                ->where('name', '!=', $name)
                ->update(['name' => $name]);
        }
    }
};

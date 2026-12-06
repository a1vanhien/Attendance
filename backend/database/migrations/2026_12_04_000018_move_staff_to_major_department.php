<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * CHUẨN HOÁ ĐƠN VỊ CỦA GIẢNG VIÊN / NHÂN SỰ: KHOA → NGÀNH.
 *
 * Mô hình đơn vị: Trường → Khoa → Ngành → Lớp.
 *
 * Sau các migration trước:
 * - Lớp học / học phần đã trỏ đúng NGÀNH.
 * - Sinh viên đã trỏ NGÀNH của lớp mình học.
 *
 * Nhưng giảng viên / nhân sự còn 339 tài khoản đang trỏ tới KHOA (cấp 1).
 * Điều này khiến:
 * - Phạm vi quyền theo đơn vị không nhất quán với lớp mà GV phụ trách
 *   (144 GV phụ trách lớp ở đơn vị khác với đơn vị của mình).
 * - Bộ lọc "theo khoa" không nhóm đúng.
 *
 * Xử lý: chuyển GV / nhân sự đang ở KHOA sang NGÀNH con của khoa đó
 * (mỗi khoa chỉ còn 1 ngành sau khi chuẩn hoá).
 */
return new class extends Migration
{
    public function up(): void
    {
        $staffRoleIds = DB::table('roles')
            ->where('member_kind', '!=', 'student')
            ->pluck('id');

        if ($staffRoleIds->isEmpty()) {
            return;
        }

        $members = DB::table('organization_members')
            ->whereIn('role_id', $staffRoleIds)
            ->whereNotNull('department_id')
            ->get(['id', 'department_id']);

        foreach ($members as $member) {
            $department = DB::table('departments')
                ->where('id', $member->department_id)
                ->whereNull('deleted_at')
                ->first();

            if ($department === null || $department->type !== 'faculty') {
                continue;
            }

            // Ngành con của khoa (lấy ngành đầu tiên còn tồn tại).
            $major = DB::table('departments')
                ->where('parent_id', $department->id)
                ->where('type', 'major')
                ->whereNull('deleted_at')
                ->orderBy('id')
                ->first();

            if ($major === null) {
                continue;
            }

            DB::table('organization_members')
                ->where('id', $member->id)
                ->update(['department_id' => $major->id]);
        }
    }

    public function down(): void
    {
        // Không khôi phục — dữ liệu đã đúng cấu trúc.
    }
};

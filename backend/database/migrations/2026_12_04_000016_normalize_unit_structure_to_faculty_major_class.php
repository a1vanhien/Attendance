<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * CHUẨN HOÁ CẤU TRÚC ĐƠN VỊ: Trường → Khoa → Ngành → Lớp.
 *
 * Hiện trạng (sai):
 * - `departments` có dữ liệu 3 cấp: Khoa (`faculty`) → Ngành (`major`) và
 *   "Chuyên ngành" (`major`, CÙNG cấp với Ngành — cả hai đều là con của Khoa).
 * - Mỗi sinh viên bị gán `organization_members.department_id` vào CẢ 3 đơn vị
 *   → 1 sinh viên xuất hiện ở nhiều nơi; bộ lọc "Khoa + Ngành" giao nhau ra
 *   0 bản ghi (vì SV không thuộc đồng thời khoa và ngành).
 *
 * Mô hình đích:
 *   Trường (organization) → Khoa (faculty) → Ngành (major) → Lớp (classes)
 *
 * Ràng buộc:
 * - 1 sinh viên thuộc **1 lớp**  (đã có UNIQUE `class_member_student_uniq`)
 * - 1 lớp thuộc **1 ngành**     (`classes.department_id`)
 * - 1 ngành thuộc **1 khoa**     (`departments.parent_id`)
 *
 * Xử lý dữ liệu:
 * 1) "Chuyên ngành" → chuyển lớp / học phần / thành viên về "Ngành" anh em
 *    (cùng khoa cha, tên bắt đầu bằng "Ngành"), rồi soft-delete.
 * 2) Sinh viên: `organization_members.department_id` → NGÀNH của lớp mà SV
 *    đang học (không đặt NULL — giữ nguyên để các màn hình khác hoạt động;
 *    khoa của SV suy ra qua ngành → cha).
 * 3) Giảng viên / nhân sự: giữ `department_id` (thuộc khoa/ngành của mình).
 */
return new class extends Migration
{
    public function up(): void
    {
        $this->migrateChuyenNganh();
        $this->syncStudentDepartments();
    }

    public function down(): void
    {
        // Không khôi phục lại "Chuyên ngành" — dữ liệu đã được chuẩn hoá.
    }

    /**
     * Chuyển mọi tham chiếu từ "Chuyên ngành" sang "Ngành" anh em, rồi xoá mềm.
     */
    protected function migrateChuyenNganh(): void
    {
        $chuyenNganhs = DB::table('departments')
            ->where('type', 'major')
            ->where('name', 'like', 'Chuyên ngành%')
            ->whereNull('deleted_at')
            ->get();

        foreach ($chuyenNganhs as $chuyenNganh) {
            // Ngành anh em: cùng khoa cha, tên bắt đầu bằng "Ngành".
            $nganh = DB::table('departments')
                ->where('organization_id', $chuyenNganh->organization_id)
                ->where('parent_id', $chuyenNganh->parent_id)
                ->where('type', 'major')
                ->where('name', 'like', 'Ngành%')
                ->whereNull('deleted_at')
                ->orderBy('id')
                ->first();

            // Không tìm thấy ngành anh em → giữ nguyên để xem lại thủ công.
            if ($nganh === null) {
                continue;
            }

            // Lớp học.
            DB::table('classes')
                ->where('department_id', $chuyenNganh->id)
                ->update(['department_id' => $nganh->id]);

            // Học phần.
            DB::table('courses')
                ->where('department_id', $chuyenNganh->id)
                ->update(['department_id' => $nganh->id]);

            // Thành viên (giảng viên / nhân sự).
            DB::table('organization_members')
                ->where('department_id', $chuyenNganh->id)
                ->update(['department_id' => $nganh->id]);

            // Soft-delete đơn vị "Chuyên ngành".
            DB::table('departments')
                ->where('id', $chuyenNganh->id)
                ->update(['deleted_at' => now()]);
        }
    }

    /**
     * Đồng bộ `department_id` của SINH VIÊN theo NGÀNH của lớp mà SV học.
     *
     * SV thuộc LỚP → lớp thuộc NGÀNH → ngành thuộc KHOA.
     * Ta gán `department_id` = ngành của lớp để:
     * - không trùng lặp (chỉ 1 đơn vị cho mỗi SV),
     * - các màn hình khác (lọc, hiển thị) không bị hỏng.
     */
    protected function syncStudentDepartments(): void
    {
        $studentRoleIds = DB::table('roles')
            ->where('member_kind', 'student')
            ->pluck('id');

        if ($studentRoleIds->isEmpty()) {
            return;
        }

        // Lấy cặp [member_id => department_id (ngành của lớp)].
        $pairs = DB::table('class_members')
            ->join('classes', 'classes.id', '=', 'class_members.class_id')
            ->where('class_members.role', 'student')
            ->whereNotNull('classes.department_id')
            ->orderBy('class_members.id')
            ->get(['class_members.member_id', 'classes.department_id'])
            ->groupBy('member_id')
            ->map(fn ($rows): int => (int) $rows->first()->department_id);

        foreach ($pairs as $memberId => $departmentId) {
            DB::table('organization_members')
                ->where('id', $memberId)
                ->whereIn('role_id', $studentRoleIds)
                ->update(['department_id' => $departmentId]);
        }

        // SV không gắn lớp nào → bỏ trống đơn vị (không thuộc khoa/ngành nào).
        DB::table('organization_members')
            ->whereIn('role_id', $studentRoleIds)
            ->whereNotIn('id', $pairs->keys())
            ->whereNotNull('department_id')
            ->update(['department_id' => null]);
    }
};

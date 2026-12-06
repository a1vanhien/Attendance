<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * SỬA LIÊN KẾT LỚP / HỌC PHẦN VỀ ĐÚNG NGÀNH.
 *
 * Mô hình đơn vị: Trường → Khoa → Ngành → Lớp.
 *
 * Sau migration chuẩn hoá đơn vị (`..._000016`), còn sót dữ liệu lớp học /
 * học phần đang trỏ thẳng tới KHOA (cấp 1) thay vì NGÀNH (cấp 2):
 * - `classes.department_id`  → còn 27 lớp trỏ KHOA.
 * - `courses.department_id`  → còn 20 học phần trỏ KHOA.
 *
 * Vì mỗi khoa chỉ còn đúng 1 ngành con sau khi chuẩn hoá, ta chuyển mọi
 * tham chiếu từ KHOA sang NGÀNH con tương ứng.
 *
 * Sau đó đồng bộ lại `organization_members.department_id` của sinh viên theo
 * NGÀNH của lớp mà SV đang học (SV thuộc LỚP, không thuộc trực tiếp khoa).
 */
return new class extends Migration
{
    public function up(): void
    {
        $this->moveClassesToMajor();
        $this->moveCoursesToMajor();
        $this->syncStudentDepartments();
    }

    public function down(): void
    {
        // Không khôi phục — dữ liệu đã đúng cấu trúc.
    }

    /**
     * Chuyển lớp học từ KHOA sang NGÀNH con.
     */
    protected function moveClassesToMajor(): void
    {
        $classes = DB::table('classes')
            ->join('departments', 'departments.id', '=', 'classes.department_id')
            ->where('departments.type', 'faculty')
            ->whereNull('departments.deleted_at')
            ->get(['classes.id', 'classes.department_id']);

        foreach ($classes as $class) {
            $majorId = $this->majorOf($class->department_id);

            if ($majorId === null) {
                continue;
            }

            DB::table('classes')
                ->where('id', $class->id)
                ->update(['department_id' => $majorId]);
        }
    }

    /**
     * Chuyển học phần từ KHOA sang NGÀNH con.
     */
    protected function moveCoursesToMajor(): void
    {
        $courses = DB::table('courses')
            ->join('departments', 'departments.id', '=', 'courses.department_id')
            ->where('departments.type', 'faculty')
            ->whereNull('departments.deleted_at')
            ->get(['courses.id', 'courses.department_id']);

        foreach ($courses as $course) {
            $majorId = $this->majorOf($course->department_id);

            if ($majorId === null) {
                continue;
            }

            DB::table('courses')
                ->where('id', $course->id)
                ->update(['department_id' => $majorId]);
        }
    }

    /**
     * Ngành con của một khoa (lấy ngành đầu tiên còn tồn tại).
     */
    protected function majorOf(int $facultyId): ?int
    {
        $major = DB::table('departments')
            ->where('parent_id', $facultyId)
            ->where('type', 'major')
            ->whereNull('deleted_at')
            ->orderBy('id')
            ->first();

        return $major === null ? null : (int) $major->id;
    }

    /**
     * Đồng bộ `department_id` của SINH VIÊN theo NGÀNH của lớp mà SV học.
     */
    protected function syncStudentDepartments(): void
    {
        $studentRoleIds = DB::table('roles')
            ->where('member_kind', 'student')
            ->pluck('id');

        if ($studentRoleIds->isEmpty()) {
            return;
        }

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

        // SV chưa vào lớp nào → không thuộc khoa/ngành nào.
        DB::table('organization_members')
            ->whereIn('role_id', $studentRoleIds)
            ->whereNotIn('id', $pairs->keys())
            ->whereNotNull('department_id')
            ->update(['department_id' => null]);
    }
};

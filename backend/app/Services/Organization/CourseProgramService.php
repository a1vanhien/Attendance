<?php

namespace App\Services\Organization;

use App\Models\ClassRoom;
use App\Models\CourseProgram;
use App\Models\OrganizationMember;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * Nghiệp vụ KHÓA (chương trình đào tạo).
 *
 * 1. Khi khóa KẾT THÚC -> SINH VIÊN trong các lớp của khóa được đánh dấu
 *    **tốt nghiệp** (`status = 'graduated'`, `graduated_at = ngày kết thúc khóa`).
 *    GIẢNG VIÊN (và các vai trò khác) KHÔNG BAO GIỜ bị đánh dấu tốt nghiệp.
 * 2. Sinh viên KHÔNG tốt nghiệp (nợ môn, thi trượt) -> giữ nguyên `status`,
 *    giảng viên / chủ nhiệm tự đánh dấu tốt nghiệp tay (`markGraduatedManually`).
 * 3. Khi XOÁ khóa -> xoá luôn các lớp gắn theo khóa, kèm sinh viên trong
 *    các lớp đó (thành viên chỉ thuộc 1 khóa).
 */
class CourseProgramService
{
    /**
     * Đánh dấu tốt nghiệp cho SINH VIÊN thuộc khóa đã kết thúc.
     *
     * CHỈ sinh viên (`class_members.role = 'student'`) mới được đánh dấu —
     * giảng viên phụ trách lớp vẫn là nhân sự, không "tốt nghiệp".
     *
     * @return int Số sinh viên được đánh dấu tốt nghiệp.
     */
    public function markGraduated(CourseProgram $courseProgram): int
    {
        // Chỉ khóa ĐÃ KẾT THÚC mới đánh dấu tốt nghiệp.
        if ($courseProgram->end_date === null || ! $courseProgram->end_date->isPast()) {
            return 0;
        }

        $memberIds = $this->studentIdsOf($courseProgram);

        if ($memberIds->isEmpty()) {
            return 0;
        }

        $affected = OrganizationMember::query()
            ->whereIn('id', $memberIds)
            ->where(function ($query): void {
                $query->whereNull('graduated_at')
                    ->orWhere('status', '!=', 'graduated');
            })
            ->update([
                'status' => 'graduated',
                'graduated_at' => $courseProgram->end_date,
                'updated_at' => now(),
            ]);

        return (int) $affected;
    }

    /**
     * Đánh dấu tốt nghiệp THỦ CÔNG cho một sinh viên.
     *
     * Dùng khi sinh viên thuộc khóa đã kết thúc nhưng chưa tốt nghiệp
     * (nợ môn, thi trượt...) — giảng viên / chủ nhiệm xác nhận rồi đánh dấu.
     *
     * @return bool `true` nếu thành viên đã được đánh dấu.
     */
    public function markGraduatedManually(OrganizationMember $member): bool
    {
        // Chỉ sinh viên mới "tốt nghiệp" — giảng viên không áp dụng.
        if (! $member->isStudent()) {
            return false;
        }

        if ($member->status === 'graduated' && $member->graduated_at !== null) {
            return false;
        }

        $member->forceFill([
            'status' => 'graduated',
            'graduated_at' => $member->graduated_at ?? now()->toDateString(),
            'updated_at' => now(),
        ])->save();

        return true;
    }

    /**
     * Gỡ trạng thái tốt nghiệp cho một sinh viên (mở khoá lại).
     */
    public function revokeGraduation(OrganizationMember $member): bool
    {
        if (! $member->isStudent()) {
            return false;
        }

        if ($member->status !== 'graduated') {
            return false;
        }

        $member->forceFill([
            'status' => 'active',
            'graduated_at' => null,
            'updated_at' => now(),
        ])->save();

        return true;
    }

    /**
     * Đánh dấu tốt nghiệp cho TẤT CẢ khóa đã kết thúc của tổ chức.
     *
     * @return int Tổng số thành viên được đánh dấu.
     */
    public function markGraduatedForEndedPrograms(int $organizationId): int
    {
        $total = 0;

        $programs = CourseProgram::query()
            ->where('organization_id', $organizationId)
            ->ended()
            ->get();

        foreach ($programs as $program) {
            $total += $this->markGraduated($program);
        }

        return $total;
    }

    /**
     * Xoá khóa kèm toàn bộ lớp + thành viên trong các lớp đó.
     *
     * Thành viên chỉ thuộc 1 khóa (`organization_members.course_program_id`)
     * nên các thành viên của lớp trong khóa sẽ bị gỡ khỏi lớp và xoá.
     *
     * @return array{classes: int, members: int}
     */
    public function deleteWithCascade(CourseProgram $courseProgram): array
    {
        return DB::transaction(function () use ($courseProgram): array {
            $classes = ClassRoom::query()
                ->where('organization_id', $courseProgram->organization_id)
                ->where('course_program_id', $courseProgram->getKey())
                ->get();

            $classIds = $classes->pluck('id');

            // Chỉ SINH VIÊN bị xoá khi xoá khóa — giảng viên là nhân sự của
            // tổ chức, chỉ gỡ liên kết phụ trách lớp.
            $studentIds = $this->studentIdsOf($courseProgram);

            if ($classIds->isNotEmpty()) {
                // Gỡ liên kết lớp — thành viên, phân công giảng dạy.
                DB::table('class_members')->whereIn('class_id', $classIds)->delete();
                DB::table('teaching_assignments')->whereIn('class_id', $classIds)->delete();

                // Khóa học giảng dạy lấy sinh viên từ lớp (teaching_course_members).
                $teachingCourseIds = DB::table('teaching_course_members')
                    ->whereIn('source_class_id', $classIds)
                    ->distinct()
                    ->pluck('teaching_course_id');

                if ($teachingCourseIds->isNotEmpty()) {
                    // Phiên điểm danh thuộc các khóa học giảng dạy đó.
                    $sessionIds = DB::table('attendance_sessions')
                        ->whereIn('teaching_course_id', $teachingCourseIds)
                        ->pluck('id');

                    if ($sessionIds->isNotEmpty()) {
                        DB::table('attendance_records')->whereIn('session_id', $sessionIds)->delete();
                        DB::table('attendance_sessions')->whereIn('id', $sessionIds)->delete();
                    }

                    DB::table('teaching_course_members')->whereIn('teaching_course_id', $teachingCourseIds)->delete();
                    DB::table('teaching_courses')->whereIn('id', $teachingCourseIds)->delete();
                }

                // XOÁ HẲN lớp — không giữ bản ghi ẩn.
                ClassRoom::query()->whereIn('id', $classIds)->forceDelete();
            }

            if ($studentIds->isNotEmpty()) {
                // Bản ghi liên quan tới sinh viên (yêu cầu điều chỉnh, duyệt mặt...).
                $memberIdList = $studentIds->all();

                if (DB::getSchemaBuilder()->hasTable('member_attendance_requests')) {
                    DB::table('member_attendance_requests')->whereIn('member_id', $memberIdList)->delete();
                }

                if (DB::getSchemaBuilder()->hasTable('member_face_templates')) {
                    DB::table('member_face_templates')->whereIn('member_id', $memberIdList)->delete();
                }

                if (DB::getSchemaBuilder()->hasTable('member_faces')) {
                    DB::table('member_faces')->whereIn('member_id', $memberIdList)->delete();
                }

                if (DB::getSchemaBuilder()->hasTable('member_biometric_images')) {
                    DB::table('member_biometric_images')->whereIn('member_id', $memberIdList)->delete();
                }

                // XOÁ HẲN sinh viên — bảng `organization_members` dùng soft-delete,
                // nhưng khi xoá khóa thì sinh viên phải biến mất hoàn toàn
                // (không còn hiển thị trong danh sách).
                //
                // LƯU Ý: giảng viên KHÔNG bị xoá — họ là nhân sự của tổ chức,
                // chỉ gỡ liên kết phụ trách lớp (đã xoá ở trên).
                OrganizationMember::query()->whereIn('id', $memberIdList)->forceDelete();
            }

            $courseProgram->delete();

            return [
                'classes' => $classes->count(),
                'members' => $studentIds->count(),
            ];
        });
    }

    /**
     * Danh sách lớp thuộc khóa (kèm số thành viên).
     *
     * @return Collection<int, ClassRoom>
     */
    public function classesOf(CourseProgram $courseProgram): Collection
    {
        return ClassRoom::query()
            ->where('organization_id', $courseProgram->organization_id)
            ->where('course_program_id', $courseProgram->getKey())
            ->withCount('members')
            ->orderBy('name')
            ->get();
    }

    /**
     * ID các SINH VIÊN thuộc khóa.
     *
     * Chỉ lấy bản ghi `class_members.role = 'student'` — giảng viên phụ trách
     * lớp KHÔNG bị đánh dấu tốt nghiệp khi khóa kết thúc, và cũng KHÔNG bị
     * xoá khi xoá khóa (họ là nhân sự của tổ chức).
     *
     * @return Collection<int, int>
     */
    protected function studentIdsOf(CourseProgram $courseProgram): Collection
    {
        $fromClasses = DB::table('class_members')
            ->join('classes', 'classes.id', '=', 'class_members.class_id')
            ->where('classes.organization_id', $courseProgram->organization_id)
            ->where('classes.course_program_id', $courseProgram->getKey())
            ->where('class_members.role', 'student')
            ->pluck('class_members.member_id');

        // Thành viên được gán khóa TRỰC TIẾP (không qua lớp) — chỉ tính nếu
        // là sinh viên.
        $direct = OrganizationMember::query()
            ->where('organization_id', $courseProgram->organization_id)
            ->where('course_program_id', $courseProgram->getKey())
            ->whereHas('role', fn ($query) => $query->where('member_kind', 'student'))
            ->pluck('id');

        return $fromClasses->merge($direct)->unique()->values();
    }
}

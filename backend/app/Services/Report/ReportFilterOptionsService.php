<?php

namespace App\Services\Report;

use App\Models\ClassRoom;
use App\Models\Course;
use App\Models\CourseProgram;
use App\Models\Department;
use App\Models\Organization;
use App\Services\Organization\DepartmentService;
use Illuminate\Support\Collection;

/**
 * Bộ lọc LIÊN KẾT cho trang Thống kê.
 *
 * Chuỗi liên kết: **Khoa → Ngành → Lớp → Học phần**, cộng **Khóa**.
 *
 * Quy tắc: chọn ở cấp nào thì các cấp dưới chỉ hiện thuộc cấp đã chọn:
 *  - Chọn **Khoa**   → danh sách Ngành chỉ gồm ngành của khoa đó.
 *  - Chọn **Ngành**  → danh sách Lớp chỉ gồm lớp thuộc ngành đó.
 *  - Chọn **Khóa**   → danh sách Lớp chỉ gồm lớp thuộc khóa đó.
 *  - Chọn **Lớp**    → danh sách Học phần chỉ gồm học phần của đơn vị lớp đó.
 *
 * Bảng kết quả hiển thị theo mức NHỎ NHẤT đang lọc:
 *  - Không lọc gì        → tất cả các **lớp**.
 *  - Chọn Khoa/Ngành/Khóa → tất cả các **lớp** trong phạm vi đó.
 *  - Chọn Lớp            → tất cả các **sinh viên** trong lớp đó.
 */
class ReportFilterOptionsService
{
    public function __construct(protected DepartmentService $departments) {}

    /**
     * Danh sách KHOA (cấp cao nhất) cho bộ lọc.
     *
     * @return Collection<int, Department>
     */
    public function faculties(Organization $organization): Collection
    {
        return Department::query()
            ->where('organization_id', $organization->getKey())
            ->whereNull('parent_id')
            ->orderBy('sort_order')
            ->orderBy('name')
            ->get();
    }

    /**
     * Danh sách NGÀNH thuộc khoa đã chọn (mặc định: tất cả ngành).
     *
     * @return Collection<int, Department>
     */
    public function majors(Organization $organization, ?int $facultyId = null): Collection
    {
        $query = Department::query()
            ->where('organization_id', $organization->getKey())
            ->whereNotNull('parent_id');

        if ($facultyId !== null) {
            $departmentIds = $this->unitScope($organization, $facultyId);

            if ($departmentIds !== []) {
                // Ngành nằm trong khoa (cha trực tiếp) hoặc thuộc nhánh con.
                $query->whereIn('parent_id', $departmentIds);
            }
        }

        return $query->orderBy('sort_order')->orderBy('name')->get();
    }

    /**
     * Danh sách LỚP thuộc phạm vi đang chọn.
     *
     * @return Collection<int, ClassRoom>
     */
    public function classes(
        Organization $organization,
        ?int $facultyId = null,
        ?int $majorId = null,
        ?int $courseProgramId = null,
    ): Collection {
        $query = ClassRoom::query()
            ->where('organization_id', $organization->getKey());

        $departmentIds = $this->departmentScope($organization, $facultyId, $majorId);

        if ($departmentIds !== []) {
            $query->whereIn('department_id', $departmentIds);
        }

        if ($courseProgramId !== null) {
            $query->where('course_program_id', $courseProgramId);
        }

        return $query->orderBy('name')->get();
    }

    /**
     * Danh sách HỌC PHẦN thuộc phạm vi đang chọn.
     *
     * @return Collection<int, Course>
     */
    public function courses(
        Organization $organization,
        ?int $facultyId = null,
        ?int $majorId = null,
        ?int $classId = null,
    ): Collection {
        $query = Course::query()
            ->where('organization_id', $organization->getKey());

        if ($classId !== null) {
            $classroom = ClassRoom::query()
                ->where('organization_id', $organization->getKey())
                ->find($classId);

            if ($classroom !== null) {
                $departmentIds = $this->unitScope($organization, $classroom->department_id);

                if ($departmentIds !== []) {
                    $query->whereIn('department_id', $departmentIds);
                }
            }
        } else {
            $departmentIds = $this->departmentScope($organization, $facultyId, $majorId);

            if ($departmentIds !== []) {
                $query->whereIn('department_id', $departmentIds);
            }
        }

        return $query->orderBy('name')->get();
    }

    /**
     * Danh sách KHÓA.
     *
     * @return Collection<int, CourseProgram>
     */
    public function coursePrograms(Organization $organization): Collection
    {
        return CourseProgram::query()
            ->where('organization_id', $organization->getKey())
            ->orderByDesc('start_date')
            ->orderBy('name')
            ->get();
    }

    /**
     * Tập đơn vị (khoa + ngành con) được chọn.
     *
     * @return array<int, int>
     */
    protected function departmentScope(Organization $organization, ?int $facultyId, ?int $majorId): array
    {
        $rootId = $majorId ?? $facultyId;

        if ($rootId === null) {
            return [];
        }

        return $this->unitScope($organization, $rootId);
    }

    /**
     * Tập đơn vị gồm đơn vị gốc + toàn bộ hậu duệ.
     *
     * @return array<int, int>
     */
    protected function unitScope(Organization $organization, int $unitId): array
    {
        $unit = Department::query()
            ->where('organization_id', $organization->getKey())
            ->find($unitId);

        if ($unit === null) {
            return [];
        }

        return array_values(array_unique(array_merge(
            [$unit->getKey()],
            $this->departments->descendantIds($unit)->all(),
        )));
    }
}

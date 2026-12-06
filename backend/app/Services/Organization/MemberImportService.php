<?php

namespace App\Services\Organization;

use App\Models\ClassRoom;
use App\Models\Department;
use App\Models\Organization;
use App\Models\OrganizationMember;
use App\Models\Role;
use App\Models\User;
use App\Services\Organization\ClassAssignmentPolicy;
use App\Support\Vertical\VerticalProfile;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * Import thành viên hàng loạt từ file CSV / XLSX.
 *
 * Đây là cơ chế CẤP TÀI KHOẢN TỰ ĐỘNG của hệ thống:
 *
 * - Học sinh / sinh viên / nhân viên: tổ chức tải danh sách email + ngày
 * sinh lên, hệ thống tự tạo tài khoản với mật khẩu = ngày sinh
 * (`ddmmyyyy`), bắt buộc đổi mật khẩu ở lần đăng nhập đầu tiên.
 * - Giáo viên / giảng viên / quản lý: tổ chức tạo tự động qua danh sách
 * (kèm cột `role` và `classes`) hoặc tạo thủ công từ form thành viên.
 *
 * Cột bắt buộc: `full_name`, `dob`, `role`. Các cột khác là tuỳ chọn.
*/
class MemberImportService
{
    /**
     * Kết quả import.
     *
     * @var array{created: int, skipped: int, errors: array<int, string>}
    */
    protected array $result = ['created' => 0, 'skipped' => 0, 'errors' => [], 'created_classes' => []];

    /**
     * @param  string  $csv  Nội dung file CSV.
     * @return array{created: int, skipped: int, errors: array<int, string>}
    */
    public function import(Organization $organization, string $csv): array
    {
        $this->result = ['created' => 0, 'skipped' => 0, 'errors' => [], 'created_classes' => []];

        $rows = $this->parse($csv);

        if ($rows === []) {
            $this->result['errors'][] = 'File không có dữ liệu.';

            return $this->result;
        }

        $header = array_shift($rows);
        $index = $this->mapHeader($header);

        if (! isset($index['full_name'])) {
            $this->result['errors'][] = 'File thiếu cột bắt buộc "full_name" (họ tên).';

            return $this->result;
        }

        if (! isset($index['dob'])) {
            $this->result['errors'][] = 'File thiếu cột bắt buộc "dob" (ngày sinh) — mật khẩu đăng nhập được sinh từ ngày sinh.';

            return $this->result;
        }

        foreach ($rows as $line => $row) {
            $this->importRow($organization, $row, $index, $line + 2);
        }

        return $this->result;
    }

    /**
     * Nội dung mẫu CSV theo loại tổ chức (vertical).
    */
    public static function templateCsv(?VerticalProfile $vertical = null): string
    {
        $vertical ??= \App\Support\Vertical\OrganizationVertical::university();

        $lines = [
            'full_name,member_code,email,dob,phone,role,department_code,classes,class_code',
            'Nguyễn Văn A,SV-001,a@example.com,12/05/2003,0900000001,student,,,LOP01',
            'Trần Thị B,GV-001,b@example.com,03/11/1988,0900000002,instructor,,LOP01|LOP02,',
        ];

        return implode("\n", $lines)."\n";
    }

    /**
     * @param  array<string, int>  $index
     * @param  array<int, string>  $row
    */
    protected function importRow(Organization $organization, array $row, array $index, int $line): void
    {
        $fullName = trim((string) ($row[$index['full_name']] ?? ''));

        if ($fullName === '') {
            $this->result['skipped']++;

            return;
        }

        $email = isset($index['email']) ? trim((string) ($row[$index['email']] ?? '')) : '';
        $email = $email !== '' && filter_var($email, FILTER_VALIDATE_EMAIL) ? $email : null;

        // Ngày sinh — BẮT BUỘC (dùng làm mật khẩu mặc định ddmmyyyy).
        $dob = null;
        if (isset($index['dob']) && ($raw = trim((string) ($row[$index['dob']] ?? ''))) !== '') {
            $dob = $this->parseDate($raw);

            if ($dob === null) {
                $this->result['errors'][] = "Dòng {$line}: ngày sinh \"{$raw}\" không hợp lệ.";

                return;
            }
        }

        if ($dob === null) {
            $this->result['errors'][] = "Dòng {$line}: thiếu ngày sinh — mật khẩu đăng nhập được sinh từ ngày sinh (ddmmyyyy).";

            return;
        }

        // Vai trò (slug) — BẮT BUỘC. "Loại thành viên" đã gộp vào vai trò.
        $roleSlug = isset($index['role']) ? trim((string) ($row[$index['role']] ?? '')) : '';
        $roleSlug = $this->resolveRoleSlug($roleSlug);

        if ($roleSlug === null) {
            $this->result['errors'][] = "Dòng {$line}: vai trò không hợp lệ (chỉ nhận: org-owner, instructor, student).";

            return;
        }

        $role = Role::query()
            ->where('organization_id', $organization->getKey())
            ->where('slug', $roleSlug)
            ->first();

        if ($role === null) {
            // Tự provision vai trò chuẩn nếu tổ chức chưa có (VD. import vào
            // tổ chức tạo trước khi bộ vai trò chuẩn được bổ sung).
            $role = app(\App\Services\Rbac\OrganizationRoleService::class)
                ->ensureRole($organization, $roleSlug);
        }

        if ($role === null) {
            $this->result['errors'][] = "Dòng {$line}: vai trò \"{$roleSlug}\" không tồn tại trong tổ chức này.";

            return;
        }

        $departmentId = null;
        if (isset($index['department_code']) && ($code = trim((string) ($row[$index['department_code']] ?? ''))) !== '') {
            $department = Department::query()
                ->where('organization_id', $organization->getKey())
                ->where('code', $code)
                ->first();

            if ($department === null) {
                $this->result['errors'][] = "Dòng {$line}: mã đơn vị \"{$code}\" không tồn tại.";
            } else {
                $departmentId = $department->getKey();
            }
        }

        // Danh sách lớp phụ trách (mã lớp, phân cách bằng dấu |) — dành cho GIÁO VIÊN.
        $classes = [];
        if (isset($index['classes'])) {
            $classes = array_filter(array_map(
                'trim',
                explode('|', (string) ($row[$index['classes']] ?? ''))
            ));
        }

        // Giới hạn số lớp phụ trách cho mỗi giảng viên (cấu hình tổ chức).
        if ($classes !== [] && $role->isTeacherKind()) {
            $message = app(ClassAssignmentPolicy::class)->validateCount($organization, count($classes));

            if ($message !== null) {
                $this->result['errors'][] = "Dòng {$line}: {$message}";

                return;
            }
        }

        // Lớp HỌC của sinh viên (mã lớp) — sinh viên được gắn vào lớp này.
        $classCode = isset($index['class_code']) ? trim((string) ($row[$index['class_code']] ?? '')) : '';
        $classCode = $classCode !== '' ? $classCode : null;

        $memberCode = isset($index['member_code']) ? trim((string) ($row[$index['member_code']] ?? '')) : '';
        $memberCode = $memberCode !== '' ? $memberCode : $this->generateCode($organization, $role->codePrefix());

        if (OrganizationMember::query()
            ->where('organization_id', $organization->getKey())
            ->where('member_code', $memberCode)
            ->exists()
        ) {
            $this->result['skipped']++;

            return;
        }

        if ($email !== null && User::query()->whereRaw('LOWER(email) = ?', [Str::lower($email)])->exists()) {
            $this->result['errors'][] = "Dòng {$line}: email \"{$email}\" đã được sử dụng bởi một tài khoản khác trong hệ thống.";

            return;
        }

        try {
            DB::transaction(function () use ($organization, $fullName, $email, $memberCode, $role, $departmentId, $dob, $classes, $classCode, $line, $index, $row): void {
                $phone = isset($index['phone']) ? trim((string) ($row[$index['phone']] ?? '')) : '';
                $phone = $phone !== '' ? $phone : null;

                $loginEmail = $email ?? app(MemberService::class)->placeholderEmail($organization, $memberCode);

                $user = User::create([
                    'name' => $fullName,
                    'email' => $loginEmail,
                    'password' => app(MemberService::class)->defaultPassword($dob),
                    'organization_id' => $organization->getKey(),
                    'phone' => $phone,
                    'must_change_password' => true,
                    'email_verified_at' => now(),
                ]);

                $member = OrganizationMember::create([
                    'organization_id' => $organization->getKey(),
                    'user_id' => $user->getKey(),
                    'role_id' => $role->getKey(),
                    'member_code' => $memberCode,
                    'full_name' => $fullName,
                    'email' => $email,
                    'phone' => $phone,
                    'department_id' => $departmentId,
                    'status' => 'active',
                    'joined_at' => now()->toDateString(),
                    'dob' => $dob,
                ]);

                // Gán vai trò (đúng 1 vai trò cho mỗi tài khoản).
                app(MemberService::class)->assignRole($member, $role);

                // Giáo viên phụ trách lớp (nếu có).
                if ($classes !== []) {
                    app(MemberService::class)->syncTeachingAssignments($organization, $member, $classes);
                }

                // Sinh viên được gắn vào lớp học (cột `class_code`).
                if ($classCode !== null) {
                    $this->attachToClass($organization, $member, $classCode, $line);
                }
            });
        } catch (\Throwable $e) {
            $this->result['errors'][] = "Dòng {$line}: không tạo được tài khoản (".$e->getMessage().').';

            return;
        }

        $this->result['created']++;
    }

    /**
     * Gắn sinh viên vào lớp học theo mã lớp.
     *
     * Lớp được tạo tự động nếu chưa tồn tại (tổ chức chỉ cần cung cấp danh
     * sách sinh viên kèm mã lớp — hệ thống tự sinh tài khoản và lớp).
    */
    protected function attachToClass(Organization $organization, OrganizationMember $member, string $classCode, int $line): void
    {
        $classroom = ClassRoom::query()
            ->where('organization_id', $organization->getKey())
            ->where('code', $classCode)
            ->first();

        if ($classroom === null) {
            $classroom = ClassRoom::query()->create([
                'organization_id' => $organization->getKey(),
                'department_id' => $member->department_id,
                'code' => $classCode,
                'name' => $classCode,
                'status' => 'active',
            ]);

            $this->result['created_classes'][] = $classCode;
        }

        $classroom->members()->syncWithoutDetaching([
            $member->getKey() => [
                'role' => 'student',
                'joined_at' => now()->toDateString(),
            ],
        ]);
    }

    /**
     * Phân tích ngày sinh theo các định dạng phổ biến của Việt Nam.
     *
     * Ưu tiên `dd/mm/yyyy` (mặc định khi nhập tay), sau đó `dd-mm-yyyy`,
     * rồi `yyyy-mm-dd` (định dạng ISO).
    */
    protected function parseDate(string $raw): ?string
    {
        $raw = trim($raw);

        foreach (['d/m/Y', 'd-m-Y', 'd.m.Y', 'Y-m-d', 'd/m/y', 'd-m-y'] as $format) {
            try {
                $parsed = Carbon::createFromFormat($format, $raw);
            } catch (\Throwable) {
                continue;
            }

            if ($parsed !== false && $parsed->format($format) === $raw) {
                return $parsed->toDateString();
            }
        }

        return null;
    }

    /**
     * Chuẩn hoá slug vai trò từ CSV (cho phép nhập nhãn tiếng Việt).
    */
    protected function resolveRoleSlug(string $raw): ?string
    {
        if ($raw === '') {
            return null;
        }

        $normalized = match (mb_strtolower($raw)) {
            'chủ tổ chức', 'chủ tổ chức', 'chutoc' => 'org-owner',
            // Vai trò "Trưởng đơn vị / Trưởng khoa" đã được gộp vào
            // "Giảng viên" → nhập tên này vẫn quy về giảng viên.
            'trưởng khoa', 'trưởng khối', 'trưởng đơn vị', 'quản lý',
            'giáo viên', 'giảng viên', 'gv' => 'instructor',
            'học sinh', 'sinh viên', 'học viên', 'sv' => 'student',
            default => $raw,
        };

        return in_array($normalized, ['org-owner', 'instructor', 'student'], true)
            ? $normalized
            : null;
    }

    /**
     * Đọc CSV (hỗ trợ dấu phẩy và dấu chấm phẩy).
     *
     * @return array<int, array<int, string>>
    */
    protected function parse(string $csv): array
    {
        $csv = preg_replace('/^\xEF\xBB\xBF/', '', $csv) ?? $csv;
        $rows = [];

        foreach (preg_split('/\r\n|\r|\n/', $csv) ?: [] as $line) {
            if (trim($line) === '') {
                continue;
            }

            $rows[] = str_getcsv($line, ';');

            // Nếu dòng không có dấu phẩm, thử lại với dấu phẩm.
            if (count($rows[count($rows) - 1]) === 1) {
                $rows[count($rows) - 1] = str_getcsv($line, ',');
            }
        }

        return $rows;
    }

    /**
     * @param  array<int, string>  $header
     * @return array<string, int>
    */
    protected function mapHeader(array $header): array
    {
        $map = [
            'full_name' => ['full_name', 'ho_ten', 'họ tên', 'name', 'ten'],
            'member_code' => ['member_code', 'ma', 'mã', 'ma_thanh_vien', 'code'],
            'email' => ['email', 'mail'],
            'phone' => ['phone', 'dien_thoai', 'điện thoại', 'sdt'],
            'dob' => ['dob', 'ngay_sinh', 'ngày sinh', 'birthday', 'birth_date', 'date_of_birth'],
            'department_code' => ['department_code', 'ma_don_vi', 'mã đơn vị', 'department'],
            'role' => ['role', 'vai_tro', 'vai trò'],
            'classes' => ['classes', 'lop', 'lớp', 'class', 'class_codes'],
            'class_code' => ['class_code', 'ma_lop', 'mã lớp', 'lop_hoc', 'lớp học', 'class'],
        ];

        $index = [];

        foreach ($header as $position => $column) {
            $normalized = Str::lower(trim((string) $column));

            foreach ($map as $key => $aliases) {
                if (in_array($normalized, $aliases, true) && ! isset($index[$key])) {
                    $index[$key] = $position;
                }
            }
        }

        return $index;
    }

    protected function generateCode(Organization $organization, string $prefix): string
    {
        $prefix = strtoupper($prefix) ?: 'TV';

        $base = $prefix.'-'.now()->format('ymd');
        $code = $base;
        $suffix = 0;

        while (OrganizationMember::query()
            ->where('organization_id', $organization->getKey())
            ->where('member_code', $code)
            ->exists()
        ) {
            $suffix++;
            $code = $base.'-'.str_pad((string) $suffix, 2, '0', STR_PAD_LEFT);
        }

        return $code;
    }
}

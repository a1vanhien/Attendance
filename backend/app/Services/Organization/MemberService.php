<?php

namespace App\Services\Organization;

use App\Models\ClassRoom;
use App\Models\Department;
use App\Models\Organization;
use App\Models\OrganizationMember;
use App\Models\Role;
use App\Models\TeachingAssignment;
use App\Models\User;
use App\Services\Organization\ClassAssignmentPolicy;
use App\Services\Rbac\OrganizationRoleService;
use App\Services\Subscription\QuotaService;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

/**
 * Quản lý thành viên của tổ chức.
 *
 * Mỗi thành viên gắn với đúng một tài khoản `users` để có thể đăng nhập
 * cổng thành viên. Tài khoản được tạo kèm mật khẩu tạm thời, buộc đổi khi
 * đăng nhập lần đầu.
 */
class MemberService
{
    /**
     * Tạo thành viên mới kèm tài khoản đăng nhập.
     *
     * @param  array<string, mixed>  $data
     */
    public function create(Organization $organization, array $data): OrganizationMember
    {
        // Vai trò là bắt buộc — "loại thành viên" đã được gộp vào vai trò.
        $role = $this->resolveRole($organization, $data['role'] ?? null);

        // Mã thành viên không bắt buộc nhập — sinh tự động theo vai trò
        // (GV-*, SV-*, NV-*) nếu người dùng bỏ trống.
        $data['member_code'] = $this->resolveMemberCode(
            $organization,
            $data['member_code'] ?? null,
            $role,
        );

        return DB::transaction(function () use ($organization, $data, $role): OrganizationMember {
            $email = $data['email'] ?? null;

            if ($email === null || $email === '') {
                $email = $this->placeholderEmail($organization, $data['member_code']);
            } else {                // `users.email` là UNIQUE TOÀN HỆ THỐNG. Chặn tại tầng service
                // để các luồng gọi trực tiếp (API, seeder, import) không làm
                // vỡ ràng buộc unique và sinh lỗi 500.
                $normalized = Str::lower(trim($email));

                if (User::query()->whereRaw('LOWER(email) = ?', [$normalized])->exists()) {
                    throw ValidationException::withMessages([
                        'email' => 'Email này đã được sử dụng bởi một tài khoản khác trong hệ thống.',
                    ]);
                }

                $email = $normalized;
            }

            $user = User::create([
                'name' => $data['full_name'],
                'email' => $email,
                'password' => $data['password'] ?? $this->defaultPassword($data['dob'] ?? null),
                'organization_id' => $organization->getKey(),
                'phone' => $data['phone'] ?? null,
                'must_change_password' => true,
                'email_verified_at' => now(),
            ]);

            $member = OrganizationMember::create([
                'organization_id' => $organization->getKey(),
                'user_id' => $user->getKey(),
                'role_id' => $role->getKey(),
                'member_code' => $data['member_code'],
                'full_name' => $data['full_name'],
                'email' => $data['email'] ?? null,
                'phone' => $data['phone'] ?? null,
                'department_id' => $data['department_id'] ?? null,
                'status' => $data['status'] ?? 'active',
                // Ngày tham gia luôn là hôm nay — người dùng không tự nhập.
                'joined_at' => now()->toDateString(),
                'dob' => $data['dob'] ?? null,
                'gender' => $data['gender'] ?? 'unknown',
            ]);

            // Gán vai trò (đúng 1) cho cả hồ sơ thành viên và tài khoản.
            $this->assignRole($member, $role);

            // Phân công phụ trách lớp — CHỈ dành cho giáo viên.
            //
            // LƯU Ý (lỗi cũ): trước đây gọi cho MỌI vai trò, kể cả sinh viên
            // → sinh viên bị ghi vào `teaching_assignments` và hiện thành
            // "giáo viên phụ trách" của lớp (sai). Trưởng khoa không phụ trách
            // lớp nên cũng không gán.
            if ($role->isTeacherKind() && $role->slug !== 'dept-head') {
                $this->syncTeachingAssignments($organization, $member, $data['classes'] ?? []);
            }

            // Ghi danh vào lớp — dành cho sinh viên (bắt buộc thuộc lớp).
            if ($role->isStudentKind()) {
                $this->syncEnrollments($organization, $member, $data['classes'] ?? []);
            }

            // Trưởng đơn vị (trưởng khoa) — đánh dấu là người phụ trách khoa.
            if ($role->slug === 'dept-head' && ! empty($data['department_id'])) {
                $this->assignDepartmentLeader($organization, $member, (int) $data['department_id']);
            }

            return $member;
        });
        // GĐ8 (8.3): cộng bộ đếm thành viên của kỳ hiện tại.
        app(QuotaService::class)->increment($organization, 'members');
    }

    /**
     * Tìm vai trò hệ thống của tổ chức theo slug.
     *
     * @throws \Illuminate\Validation\ValidationException khi slug không hợp lệ.
     */
    public function resolveRole(Organization $organization, ?string $slug): Role
    {
        $slug = trim((string) $slug);

        if ($slug === '') {
            throw ValidationException::withMessages([
                'role' => 'Vui lòng chọn vai trò cho tài khoản.',
            ]);
        }

        $role = Role::query()
            ->where('organization_id', $organization->getKey())
            ->where('slug', $slug)
            ->first();

        if ($role === null) {
            $role = app(OrganizationRoleService::class)->ensureRole($organization, $slug);
        }

        if ($role === null) {
            throw ValidationException::withMessages([
                'role' => 'Vai trò không hợp lệ với tổ chức này.',
            ]);
        }

        return $role;
    }

    /**
     * Ghi danh sinh viên vào lớp (nguồn sự thật: `class_members`).
     *
     * Sinh viên BẮT BUỘC phải thuộc ít nhất một lớp — đây là điều kiện để
     * hệ thống tính được danh sách lớp, điểm danh và báo cáo.
     *
     * Mỗi sinh viên chỉ thuộc **1 lớp** (có thể học nhiều học phần trong lớp
     * đó). Vượt quá sẽ bị chặn ngay ở tầng service.
     *
     * Đồng bộ 2 chiều: lớp được chọn thì ghi danh, lớp KHÔNG còn được chọn
     * thì bỏ ghi danh (bỏ tick trên UI phải được lưu).
     *
     * @param  array<int, string|int>  $classCodes  Mã lớp hoặc id lớp.
     */
    public function syncEnrollments(
        Organization $organization,
        OrganizationMember $member,
        array $classCodes,
    ): void {
        $classIds = $this->resolveClassIds($organization, $classCodes);

        $message = app(ClassAssignmentPolicy::class)->validateStudentClassCount(count($classIds));

        if ($message !== null) {
            throw ValidationException::withMessages(['classes' => $message]);
        }

        // Gỡ các lớp không còn được chọn (bỏ tick phải được lưu).
        $current = $member->classes()
            ->wherePivot('role', 'student')
            ->pluck('classes.id')
            ->map(fn ($id): int => (int) $id)
            ->all();

        foreach (array_diff($current, $classIds) as $classId) {
            ClassRoom::query()
                ->whereKey($classId)
                ->first()
                ?->members()
                ->wherePivot('role', 'student')
                ->detach($member->getKey());
        }

        foreach ($classIds as $classId) {
            ClassRoom::query()
                ->whereKey($classId)
                ->first()
                ?->members()
                ->syncWithoutDetaching([
                    $member->getKey() => [
                        'role' => 'student',
                        'joined_at' => now(),
                    ],
                ]);
        }
    }

    /**
     * Đánh dấu thành viên là người phụ trách của một đơn vị (khoa / phòng ban).
     *
     * Dùng cho vai trò "Trưởng khoa" (`dept-head`). Đơn vị chỉ có một
     * người phụ trách — gán lại sẽ thay thế người cũ.
     */
    public function assignDepartmentLeader(
        Organization $organization,
        OrganizationMember $member,
        int $departmentId,
    ): void {
        Department::query()
            ->where('organization_id', $organization->getKey())
            ->whereKey($departmentId)
            ->update(['leader_member_id' => $member->getKey()]);
    }

    /**
     * Gỡ chức "phụ trách đơn vị" khi thành viên không còn là trưởng đơn vị.
     */
    public function revokeDepartmentLeader(OrganizationMember $member): void
    {
        Department::query()
            ->where('leader_member_id', $member->getKey())
            ->update(['leader_member_id' => null]);
    }

    /**
     * Chuyển danh sách mã lớp / id lớp thành id lớp hợp lệ của tổ chức.
     *
     * @param  array<int, string|int>  $codes
     * @return array<int, int>
     */
    protected function resolveClassIds(Organization $organization, array $codes): array
    {
        $codes = array_values(array_filter(array_map(
            fn ($value): string => trim((string) $value),
            $codes
        ), fn (string $value): bool => $value !== ''));

        if ($codes === []) {
            return [];
        }

        $ids = array_values(array_filter($codes, 'is_numeric'));

        return ClassRoom::query()
            ->where('organization_id', $organization->getKey())
            ->where(function ($query) use ($codes, $ids): void {
                $query->whereIn('code', $codes);

                if ($ids !== []) {
                    $query->orWhereIn('id', $ids);
                }
            })
            ->pluck('id')
            ->map(fn ($id): int => (int) $id)
            ->unique()
            ->values()
            ->all();
    }

    /**
     * Gán / bỏ gán giáo viên phụ trách các lớp.
     *
     * Giới hạn số lớp phụ trách cho mỗi giảng viên (cấu hình trong "Cài đặt
     * tổ chức" → "Cấu trúc") được kiểm tra ở đây để mọi luồng gọi trực tiếp
     * (API, import, seed) đều bị chặn.
     *
     * @param  array<int, string|int>  $classCodes  Mã lớp hoặc id lớp.
     */
    public function syncTeachingAssignments(
        Organization $organization,
        OrganizationMember $member,
        array $classCodes,
    ): void {
        $codes = array_values(array_filter(array_map(
            fn ($value): string => trim((string) $value),
            $classCodes
        ), fn (string $value): bool => $value !== ''));

        // Không chọn lớp nào → gỡ toàn bộ lớp phụ trách (bỏ tick phải được lưu).
        if ($codes === []) {
            $this->detachTeachingAssignments($organization, $member);

            return;
        }

        $classIds = $this->resolveClassIds($organization, $codes);

        $message = app(ClassAssignmentPolicy::class)->validateCount($organization, count($classIds));

        if ($message !== null) {
            throw ValidationException::withMessages(['classes' => $message]);
        }

        // Gỡ các lớp không còn được chọn.
        $this->detachTeachingAssignments($organization, $member, $classIds);

        foreach ($classIds as $classId) {
            TeachingAssignment::updateOrCreate(
                [
                    'class_id' => $classId,
                    'member_id' => $member->getKey(),
                ],
                [
                    'organization_id' => $organization->getKey(),
                    'starts_on' => now()->toDateString(),
                ],
            );

            // Đồng bộ bảng `class_members` (giữ tương thích ngược).
            ClassRoom::query()
                ->whereKey($classId)
                ->first()
                ?->members()
                ->syncWithoutDetaching([
                    $member->getKey() => ['role' => 'lecturer', 'joined_at' => now()],
                ]);
        }
    }

    /**
     * Gỡ các lớp phụ trách không còn được chọn.
     *
     * @param  array<int, int>|null  $keepClassIds  Danh sách id lớp giữ lại;
     *                                           `null` = gỡ toàn bộ.
     */
    protected function detachTeachingAssignments(
        Organization $organization,
        OrganizationMember $member,
        ?array $keepClassIds = null,
    ): void {
        $current = $member->teachingAssignments()->pluck('class_id')->map(fn ($id): int => (int) $id)->all();

        $drop = $keepClassIds === null
            ? $current
            : array_diff($current, $keepClassIds);

        foreach ($drop as $classId) {
            $member->teachingAssignments()->where('class_id', $classId)->delete();

            // Gỡ khỏi `class_members` (giữ tương thích ngược).
            ClassRoom::query()
                ->whereKey($classId)
                ->first()
                ?->members()
                ->wherePivot('role', 'lecturer')
                ->detach($member->getKey());
        }
    }

    /**
     * Gán vai trò cho thành viên (đúng 1 vai trò).
     *
     * Vai trò cũ bị gỡ — không cộng dồn. Đồng bộ cả hồ sơ thành viên
     * (`organization_member_roles`) và tài khoản (`user_roles`).
     */
    public function assignRole(
        OrganizationMember $member,
        Role $role,
        ?int $grantedBy = null,
    ): void {
        $user = $member->user;

        // Hồ sơ thành viên.
        $member->roles()->detach();
        $member->roles()->attach($role->getKey(), [
            'granted_at' => now(),
            'granted_by' => $grantedBy,
        ]);

        $member->forceFill(['role_id' => $role->getKey()])->save();

        if ($user === null) {
            return;
        }

        // Tài khoản — bỏ các vai trò tổ chức cũ, giữ lại vai trò nền tảng.
        foreach ($user->roles()->where(function ($query) use ($role): void {
            $query->where('organization_id', $role->organization_id)
                ->orWhereNull('organization_id');
        })->pluck('roles.id') as $roleId) {
            if ((int) $roleId === (int) $role->getKey()) {
                continue;
            }

            $user->roles()->detach($roleId);
        }

        if (! $user->roles()->where('roles.id', $role->getKey())->exists()) {
            $user->roles()->attach($role->getKey(), [
                'granted_at' => now(),
                'granted_by' => $grantedBy,
            ]);
        }
    }

    /**
     * Đặt lại mật khẩu tài khoản thành viên theo ngày sinh (ddmmyyyy).
     *
     * Dùng khi thành viên quên mật khẩu. Mật khẩu mới bằng đúng ngày sinh,
     * thành viên vẫn phải đổi mật khẩu ở lần đăng nhập kế tiếp.
     *
     * @return array{ok: bool, message: string}
     */
    public function resetPasswordToDob(OrganizationMember $member): array
    {
        $user = $member->user;

        if ($user === null) {
            return ['ok' => false, 'message' => 'Thành viên này chưa có tài khoản đăng nhập.'];
        }

        $dob = $member->dob;

        if ($dob === null) {
            return ['ok' => false, 'message' => 'Thành viên "'.$member->full_name.'" chưa có ngày sinh nên không thể sinh mật khẩu.'];
        }

        $user->forceFill([
            'password' => $this->defaultPassword($dob),
            'remember_token' => Str::random(60),
            'must_change_password' => true,
            'password_changed_at' => now(),
            'failed_login_count' => 0,
            'locked_until' => null,
        ])->save();

        // Thu hồi phiên đang hoạt động của tài khoản bị đặt lại mật khẩu.
        DB::table('sessions')
            ->where('user_id', $user->getKey())
            ->delete();

        return [
            'ok' => true,
            'message' => 'Đã đặt lại mật khẩu cho "'.$member->full_name.'" theo ngày sinh. '
                .'Thành viên sẽ được yêu cầu đổi mật khẩu khi đăng nhập.',
        ];
    }

    /**
     * Mật khẩu mặc định cho tài khoản thành viên.
     *
     * Quy ước: mật khẩu là ngày sinh dạng `ddmmyyyy` — ví dụ sinh ngày
     * 12/05/2003 thì mật khẩu là `12052003`. Thành viên được buộc đổi mật
     * khẩu ở lần đăng nhập đầu tiên (`must_change_password`).
     *
     * Ngày sinh là BẮT BUỘC — nếu không có thì ném lỗi thay vì sinh mật
     * khẩu ngẫu nhiên (quy ước mật khẩu = ngày sinh là bất biến của hệ
     * thống nên không thể có ngoại lệ).
     *
     * @throws \InvalidArgumentException khi không có ngày sinh hợp lệ.
     */
    public function defaultPassword(mixed $dob): string
    {
        if ($dob instanceof \DateTimeInterface) {
            return $dob->format('dmY');
        }

        if (is_string($dob) && $dob !== '') {
            try {
                return \Illuminate\Support\Carbon::parse($dob)->format('dmY');
            } catch (\Throwable) {
                // Rơi xuống nhánh ném lỗi bên dưới.
            }
        }

        throw new \InvalidArgumentException('Ngày sinh là bắt buộc để sinh mật khẩu đăng nhập ban đầu.');
    }

    /**
     * Email nội bộ cho tài khoản chưa có email thật.
     *
     * Cột `users.email` là NOT NULL — thành viên chưa khai báo email vẫn cần
     * một tài khoản đăng nhập được. Email này thuộc miền nội bộ, không gửi
     * được và không dùng để nhận thông báo.
     */
    public function placeholderEmail(Organization $organization, string $memberCode): string
    {
        $base = Str::lower($organization->slug.'-'.Str::slug($memberCode));
        $base = preg_replace('/[^a-z0-9\-_.]/', '', $base) ?: 'member';

        $email = $base.'@placeholder.local';
        $suffix = 0;

        while (User::query()->where('email', $email)->exists()) {
            $suffix++;
            $email = $base.'-'.$suffix.'@placeholder.local';
        }

        return $email;
    }

    /**
     * Mã thành viên: dùng mã người dùng nhập nếu có, nếu không thì tự sinh
     * theo tiền tố của vai trò (GV/SV/NV).
     */
    public function resolveMemberCode(Organization $organization, ?string $code, Role $role): string
    {
        $code = trim((string) $code);

        if ($code !== '') {
            return $code;
        }

        return $this->uniqueMemberCode($organization, $role->codePrefix());
    }

    /**
     * Sinh mã thành viên duy nhất trong tổ chức.
     *
     * @param  string|null  $prefix  Tiền tố tuỳ chọn — mặc định theo vai trò.
     */
    public function uniqueMemberCode(Organization $organization, ?string $prefix = null): string
    {
        if ($prefix === null || $prefix === '') {
            $prefix = 'TV';
        }

        $prefix = strtoupper($prefix);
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

    /**
     * Gán / gỡ vai trò cho thành viên.
     *
     * @param  array<int, int>  $roleIds
     */
    public function syncRoles(OrganizationMember $member, array $roleIds, ?int $grantedBy = null): void
    {
        $allowed = Role::query()
            ->where('organization_id', $member->organization_id)
            ->pluck('id')
            ->all();

        $ids = collect($roleIds)
            ->map(fn ($id) => (int) $id)
            ->filter(fn (int $id) => in_array($id, $allowed, true))
            ->unique()
            ->values()
            ->all();

        // Quy tắc mới: mỗi thành viên có **đúng 1** vai trò — gán lại = thay thế.
        $roleId = $ids[0] ?? null;

        if ($roleId === null) {
            return;
        }

        $role = Role::query()->find($roleId);

        if ($role === null) {
            return;
        }

        $this->assignRole($member, $role, $grantedBy);
    }

    /**
     * Thu hồi toàn bộ quyền khi thành viên rời tổ chức.
     */
    public function revokeRoles(OrganizationMember $member): void
    {
        $member->roles()->detach();

        $member->forceFill(['role_id' => null])->save();

        $member->user?->roles()
            ->where('organization_id', $member->organization_id)
            ->detach();
    }
}

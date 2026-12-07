<?php

namespace App\Http\Controllers\Web;

use App\Http\Controllers\Controller;
use App\Models\Organization;
use App\Models\OrganizationSetting;
use App\Models\Plan;
use App\Models\Subscription;
use App\Models\User;
use App\Services\Rbac\OrganizationRoleService;
use App\Services\Subscription\TrialService;
use App\Support\Vertical\OrganizationVertical;
use Illuminate\Contracts\View\View;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

/**
 * Đăng ký tổ chức mới + hồ sơ chờ duyệt.
 *
 * Đăng ký CHỈ dành cho tổ chức — tài khoản cá nhân (học sinh, sinh viên,
 * nhân viên) không tự đăng ký mà do tổ chức cấp tự động qua danh sách.
 *
 * Tổ chức chọn loại (Tổ chức chung / Trường Đại học / Trường phổ thông) để
 * hệ thống điều chỉnh giao diện & chức năng, đồng thời chọn gói dịch vụ
 * mong muốn. Yêu cầu thuê bao được gửi ở trạng thái `pending` — Super Admin
 * duyệt trước khi kích hoạt.
*/
class RegisterController extends Controller
{
    public function show(): View
    {
        return view('auth.register', [
            'types' => Organization::publicRegistrationTypes(),
            'defaultType' => Organization::TYPE_SCHOOL,
            'plans' => Plan::query()->where('is_active', true)->orderBy('price')->get(),
            'typeDescriptions' => collect(Organization::publicRegistrationTypes())
                ->mapWithKeys(fn (string $type): array => [$type => OrganizationVertical::descriptionFor($type)])
                ->all(),
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'organization_name' => ['required', 'string', 'max:150'],
            'organization_type' => ['required', Rule::in(Organization::publicRegistrationTypes())],
            'contact_name' => ['required', 'string', 'max:120'],
            'contact_email' => ['required', 'email', 'max:190'],
            'contact_phone' => ['nullable', 'string', 'max:30'],
            'address' => ['nullable', 'string', 'max:255'],
            'tax_code' => ['nullable', 'string', 'max:50'],
            'plan_id' => ['required', 'integer', 'exists:plans,id'],
            'admin_name' => ['required', 'string', 'max:120'],
            'admin_email' => ['required', 'email', 'max:190', 'unique:users,email'],
            'admin_phone' => ['nullable', 'string', 'max:30'],
            'password' => ['required', 'string', 'min:8', 'confirmed'],
            'terms' => ['accepted'],
        ], [
            'terms.accepted' => 'Bạn phải đồng ý với điều khoản sử dụng.',
            'plan_id.required' => 'Vui lòng chọn gói dịch vụ mong muốn.',
            'organization_type.in' => 'Loại tổ chức không hợp lệ.',
        ]);

        $plan = Plan::query()->findOrFail((int) $data['plan_id']);

        if (! $plan->is_active) {
            throw ValidationException::withMessages([
                'plan_id' => 'Gói dịch vụ này hiện không khả dụng. Vui lòng chọn gói khác.',
            ]);
        }

        $existing = Organization::query()
            ->where('contact_email', $data['contact_email'])
            ->exists();

        if ($existing) {
            throw ValidationException::withMessages([
                'contact_email' => 'Email liên hệ này đã được dùng để đăng ký một tổ chức khác.',
            ]);
        }

        $organization = DB::transaction(function () use ($data, $plan, $request) {
            $organization = Organization::create([
                'name' => $data['organization_name'],
                'slug' => Organization::uniqueSlug($data['organization_name']),
                'type' => $data['organization_type'],
                'status' => config('platform.auto_approve')
                    ? Organization::STATUS_ACTIVE
                    : Organization::STATUS_PENDING,
                'contact_email' => $data['contact_email'],
                'contact_phone' => $data['contact_phone'] ?? null,
                'address' => $data['address'] ?? null,
                'tax_code' => $data['tax_code'] ?? null,
                'timezone' => config('app.timezone', 'Asia/Ho_Chi_Minh'),
                'locale' => 'vi',
                'approved_at' => config('platform.auto_approve') ? now() : null,
                'activated_at' => config('platform.auto_approve') ? now() : null,
            ]);

            // GĐ9 (C-06) — cấu hình mặc định theo vertical được lưu vào bảng
            // EAV `organization_settings` (thay cho cột JSON đã bị xoá).
            $organization->profile()->create([
                'organization_id' => $organization->getKey(),
                'primary_color' => '#1e3a8a',
                'secondary_color' => '#2563eb',
            ]);

            OrganizationSetting::query()->insert(
                collect(Organization::defaultSettingsFor($data['organization_type']))
                    ->map(fn ($value, $key): array => [
                        'organization_id' => $organization->getKey(),
                        'key' => $key,
                        'value' => is_array($value)
                            ? json_encode($value, JSON_UNESCAPED_UNICODE)
                            : (is_bool($value) ? ($value ? '1' : '0') : (string) $value),
                        'type' => is_array($value)
                            ? 'json'
                            : (is_bool($value) ? 'bool' : (is_int($value) ? 'int' : 'string')),
                        'created_at' => now(),
                        'updated_at' => now(),
                    ])
                    ->values()
                    ->all()
            );

            $user = User::create([
                'name' => $data['admin_name'],
                'email' => $data['admin_email'],
                'password' => Hash::make($data['password']),
                'organization_id' => $organization->getKey(),
                'phone' => $data['admin_phone'] ?? null,
                'email_verified_at' => now(),
            ]);

            $organization->forceFill(['owner_user_id' => $user->getKey()])->save();

            // Cấp bộ vai trò chuẩn cho tổ chức mới.
            //
            // `provision()` đồng bộ cả bảng `permissions` với catalog nên
            // chủ tổ chức có đủ quyền ngay khi đăng ký (kể cả khi DB chưa
            // được seed lại sau khi thêm quyền mới).
            $roles = app(OrganizationRoleService::class);
            $roles->provision($organization);

            // Chủ tổ chức nhận role `org-owner`.
            $ownerRole = $roles->ensureRole($organization, 'org-owner');

            if ($ownerRole !== null && ! $user->roles()->where('role_id', $ownerRole->getKey())->exists()) {
                $user->roles()->attach($ownerRole->getKey(), ['granted_at' => now()]);
            }

            // Gói dùng thử: nếu gói có `trial_days`, cấp thuê bao dùng thử
            // ngay — tổ chức dùng được luôn mà không cần thanh toán.
            $trial = app(TrialService::class)->grant($organization, $plan, $user);

            if ($trial === null) {
                // Yêu cầu thuê bao — Super Admin sẽ duyệt và kích hoạt.
                Subscription::create([
                    'organization_id' => $organization->getKey(),
                    'plan_id' => $plan->getKey(),
                    'status' => Subscription::STATUS_PENDING,
                    'starts_at' => now()->toDateString(),
                    'ends_at' => now()->copy()->addDays((int) $plan->duration_days)->toDateString(),
                    'source' => Subscription::SOURCE_ORGANIZATION,
                    'requested_by_user_id' => $user->getKey(),
                ]);
            }

            return $organization;
        });

        $trialDays = (int) ($plan->trial_days ?? 0);

        if ($trialDays > 0) {
            return redirect()
                ->route('login')
                ->with('status', 'Đăng ký thành công! Gói "'.$plan->name.'" được dùng thử '
                    .$trialDays.' ngày. Bạn có thể đăng nhập và sử dụng ngay.');
        }

        return redirect()
            ->route('register.pending')
            ->with('status', 'Đăng ký thành công! Hồ sơ tổ chức "'.$organization->name.'" đang chờ Super Admin duyệt.');
    }

    public function pending(): View
    {
        return view('auth.register-pending');
    }
}

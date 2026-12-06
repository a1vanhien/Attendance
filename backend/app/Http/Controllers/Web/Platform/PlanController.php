<?php

namespace App\Http\Controllers\Web\Platform;

use App\Http\Controllers\Controller;
use App\Models\Plan;
use App\Models\Subscription;
use App\Services\Payment\PaymentService;
use Illuminate\Contracts\View\View;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Str;

/**
 * Quản lý gói dịch vụ (nền tảng).
 *
 * CRUD đầy đủ: thêm / sửa / xoá / nhân bản. Mọi thông số của gói đều
 * tùy chỉnh được (giá, hạn mức thành viên, số phiên điểm danh, số phiên
 * điểm danh bằng khuôn mặt, kỳ hạn, cổng thanh toán...).
 *
 * Xoá gói: dùng soft-delete. Nếu gói đang có thuê bao tham chiếu thì bị
 * chặn (FK `subscriptions.plan_id` là `restrictOnDelete`).
 */
class PlanController extends Controller
{
    public function index(): View
    {
        $plans = Plan::query()
            ->withCount('subscriptions')
            ->orderBy('sort_order')
            ->orderBy('price')
            ->get();

        return view('platform.plans.index', [
            'plans' => $plans,
            'gateways' => PaymentService::availableGateways(),
            'configuredGateways' => PaymentService::configuredGateways(),
        ]);
    }

    /**
     * Tạo gói dịch vụ mới.
     */
    public function store(Request $request): RedirectResponse
    {
        $data = $this->validated($request, null);

        Plan::query()->create($data + [
            'is_active' => $request->boolean('is_active', true),
        ]);

        return back()->with('status', 'Đã tạo gói dịch vụ.');
    }

    /**
     * Cập nhật gói dịch vụ.
     */
    public function update(Request $request, Plan $plan): RedirectResponse
    {
        $data = $this->validated($request, $plan);

        $plan->update($data + [
            'is_active' => $request->boolean('is_active'),
        ]);

        return back()->with('status', 'Đã cập nhật gói dịch vụ.');
    }

    /**
     * Xoá gói dịch vụ.
     *
     * Bị chặn nếu gói đang được dùng bởi thuê bao nào.
     */
    public function destroy(Plan $plan): RedirectResponse
    {
        $usedBy = Subscription::query()
            ->withoutGlobalScopes()
            ->where('plan_id', $plan->getKey())
            ->count();

        if ($usedBy > 0) {
            return back()->with('error', sprintf(
                'Không thể xoá gói "%s" vì đang có %d thuê bao sử dụng. Hãy vô hiệu hóa gói thay vì xoá.',
                $plan->name,
                $usedBy,
            ));
        }

        $plan->delete();

        return back()->with('status', 'Đã xoá gói dịch vụ.');
    }

    /**
     * Nhân bản gói dịch vụ — tiện khi tạo nhiều bậc giá.
     */
    public function duplicate(Plan $plan): RedirectResponse
    {
        $copy = $plan->replicate();
        $copy->code = $this->uniqueCopyCode($plan->code);
        $copy->name = $plan->name.' (bản sao)';
        $copy->is_active = false;
        $copy->save();

        return back()->with('status', 'Đã nhân bản gói "'.$plan->name.'".');
    }

    /**
     * Bật / tắt gói dịch vụ.
     */
    public function toggle(Plan $plan): RedirectResponse
    {
        $plan->update(['is_active' => ! $plan->is_active]);

        return back()->with('status', $plan->is_active
            ? 'Đã kích hoạt gói dịch vụ.'
            : 'Đã vô hiệu hóa gói dịch vụ.');
    }

    /**
     * Validate & chuẩn hoá dữ liệu gói.
     *
     * @return array<string, mixed>
     */
    protected function validated(Request $request, ?Plan $plan): array
    {
        $rules = [
            'code' => [
                $plan === null ? 'required' : 'nullable',
                'string', 'max:50',
                $plan === null ? 'unique:plans,code' : 'unique:plans,code,'.$plan->getKey(),
            ],
            'name' => ['required', 'string', 'max:150'],
            'description' => ['nullable', 'string', 'max:2000'],
            'price' => ['required', 'numeric', 'min:0'],
            'currency' => ['required', 'string', 'size:3'],
            'billing_period' => ['required', 'in:monthly,quarterly,yearly,lifetime'],
            'duration_days' => ['required', 'integer', 'min:1'],
            'max_members' => ['nullable', 'integer', 'min:0'],
            'max_sessions_per_month' => ['nullable', 'integer', 'min:0'],
            'max_attempts_per_month' => ['nullable', 'integer', 'min:0'],
            'max_ai_recognitions_per_month' => ['nullable', 'integer', 'min:0'],
            'max_face_enrollments_per_month' => ['nullable', 'integer', 'min:0'],
            'max_storage_mb' => ['nullable', 'integer', 'min:0'],
            'trial_days' => ['nullable', 'integer', 'min:0'],
            'sort_order' => ['nullable', 'integer', 'min:0'],
            'is_customizable' => ['nullable', 'boolean'],
            'allowed_gateways' => ['nullable', 'array'],
            'allowed_gateways.*' => ['string', 'in:'.implode(',', PaymentService::availableGateways())],
            'features_json' => ['nullable', 'array'],
            'features_json.*' => ['string', 'max:255'],
        ];

        $data = $request->validate($rules, [
            'price.required' => 'Vui lòng nhập giá gói dịch vụ.',
            'name.required' => 'Vui lòng nhập tên gói dịch vụ.',
        ]);

        // `code` không bắt buộc khi sửa — giữ nguyên code cũ.
        if (empty($data['code'])) {
            unset($data['code']);
        }

        // Số hạn mức rỗng → null (= không giới hạn).
        foreach ([
            'max_members', 'max_sessions_per_month', 'max_attempts_per_month',
            'max_ai_recognitions_per_month', 'max_face_enrollments_per_month',
            'max_storage_mb', 'trial_days',
        ] as $key) {
            if (array_key_exists($key, $data) && ($data[$key] === '' || $data[$key] === null)) {
                $data[$key] = null;
            }
        }

        $data['sort_order'] = (int) ($data['sort_order'] ?? 0);
        $data['is_customizable'] = $request->boolean('is_customizable');

        // Danh sách cổng rỗng → null (cho phép mọi cổng).
        if (array_key_exists('allowed_gateways', $data)) {
            $gateways = array_values(array_filter((array) $data['allowed_gateways']));
            $data['allowed_gateways'] = $gateways === [] ? null : $gateways;
        }

        if (array_key_exists('features_json', $data) && $data['features_json'] === []) {
            $data['features_json'] = null;
        }

        return $data;
    }

    /**
     * Sinh mã gói duy nhất cho bản sao.
     */
    protected function uniqueCopyCode(string $base): string
    {
        $slug = Str::limit($base, 40, '');
        $code = $slug.'-copy';
        $suffix = 2;

        while (Plan::query()->withTrashed()->where('code', $code)->exists()) {
            $code = $slug.'-copy-'.$suffix;
            $suffix++;
        }

        return $code;
    }
}

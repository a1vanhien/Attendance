<?php

namespace App\Http\Controllers\Web\Platform;

use App\Http\Controllers\Controller;
use App\Models\Plan;
use Illuminate\Contracts\View\View;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

class PlanController extends Controller
{
    public function index(): View
    {
        return view('platform.plans.index', [
            'plans' => Plan::query()->orderBy('code')->get(),
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'code' => ['required', 'string', 'max:50', 'unique:plans,code'],
            'name' => ['required', 'string', 'max:150'],
            'description' => ['nullable', 'string', 'max:500'],
            'price' => ['required', 'numeric', 'min:0'],
            'currency' => ['required', 'string', 'size:3'],
            'billing_period' => ['required', 'in:monthly,quarterly,yearly,lifetime'],
            'duration_days' => ['required', 'integer', 'min:1'],
            'max_members' => ['nullable', 'integer', 'min:0'],
            'max_sessions_per_month' => ['nullable', 'integer', 'min:0'],
            'max_attempts_per_month' => ['nullable', 'integer', 'min:0'],
            'max_ai_recognitions_per_month' => ['nullable', 'integer', 'min:0'],
            'features_json' => ['nullable', 'array'],
            'features_json.*' => ['string'],
        ]);

        Plan::create($data + ['is_active' => $request->boolean('is_active', true)]);

        return back()->with('status', 'Đã tạo gói dịch vụ.');
    }

    public function update(Request $request, Plan $plan): RedirectResponse
    {
        $data = $request->validate([
            'name' => ['required', 'string', 'max:150'],
            'description' => ['nullable', 'string', 'max:500'],
            'price' => ['required', 'numeric', 'min:0'],
            'currency' => ['required', 'string', 'size:3'],
            'billing_period' => ['required', 'in:monthly,quarterly,yearly,lifetime'],
            'duration_days' => ['required', 'integer', 'min:1'],
            'max_members' => ['nullable', 'integer', 'min:0'],
            'max_sessions_per_month' => ['nullable', 'integer', 'min:0'],
            'max_attempts_per_month' => ['nullable', 'integer', 'min:0'],
            'max_ai_recognitions_per_month' => ['nullable', 'integer', 'min:0'],
            'features_json' => ['nullable', 'array'],
            'features_json.*' => ['string'],
        ]);

        $plan->update($data + ['is_active' => $request->boolean('is_active')]);

        return back()->with('status', 'Đã cập nhật gói dịch vụ.');
    }

    public function toggle(Plan $plan): RedirectResponse
    {
        $plan->update(['is_active' => ! $plan->is_active]);

        return back()->with('status', $plan->is_active
            ? 'Đã kích hoạt gói dịch vụ.'
            : 'Đã vô hiệu hóa gói dịch vụ.');
    }
}

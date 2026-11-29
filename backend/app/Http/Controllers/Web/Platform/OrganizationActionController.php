<?php

namespace App\Http\Controllers\Web\Platform;

use App\Http\Controllers\Controller;
use App\Models\ActivityLog;
use App\Models\Organization;
use App\Services\Rbac\OrganizationRoleService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

class OrganizationActionController extends Controller
{
    public function __construct(
        protected OrganizationRoleService $roles,
    ) {}

    /**
     * Duyệt tổ chức: chuyển trạng thái sang active và ghi nhật thời điểm kích hoạt.
     */
    public function approve(Request $request, Organization $organization): RedirectResponse
    {
        $organization->forceFill([
            'status' => Organization::STATUS_ACTIVE,
            'approved_at' => $organization->approved_at ?? now(),
            'activated_at' => now(),
        ])->save();

        // Cấp bộ vai trò chuẩn cho tổ chức vừa được duyệt.
        $this->roles->provision($organization);

        $this->log($request, $organization, 'organization.approve', 'Duyệt tổ chức '.$organization->name);

        return back()->with('status', 'Đã duyệt tổ chức "'.$organization->name.'".');
    }

    /**
     * Tạm khóa tổ chức.
     */
    public function suspend(Request $request, Organization $organization): RedirectResponse
    {
        $organization->forceFill(['status' => Organization::STATUS_SUSPENDED])->save();

        $this->log($request, $organization, 'organization.suspend', 'Tạm khóa tổ chức '.$organization->name);

        return back()->with('status', 'Đã tạm khóa tổ chức "'.$organization->name.'".');
    }

    /**
     * Kích hoạt lại tổ chức.
     */
    public function reactivate(Request $request, Organization $organization): RedirectResponse
    {
        $organization->forceFill(['status' => Organization::STATUS_ACTIVE])->save();

        $this->log($request, $organization, 'organization.reactivate', 'Kích hoạt lại tổ chức '.$organization->name);

        return back()->with('status', 'Đã kích hoạt lại tổ chức "'.$organization->name.'".');
    }

    protected function log(Request $request, Organization $organization, string $action, string $description): void
    {
        ActivityLog::create([
            'organization_id' => $organization->getKey(),
            'actor_type' => 'user',
            'actor_id' => $request->user()?->getKey(),
            'action' => $action,
            'description' => $description,
            'ip_address' => $request->ip(),
            'user_agent' => substr((string) $request->userAgent(), 0, 255),
        ]);
    }
}

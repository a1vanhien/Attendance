<?php

namespace App\Http\Controllers\Web\Organization;

use App\Http\Controllers\Controller;
use App\Http\Controllers\Web\Organization\Concerns\RedirectsToSettingsHub;
use App\Models\Organization;
use App\Models\UserLoginAttempt;
use App\Services\Organization\OrganizationSecurityService;
use App\Services\Security\LoginDeviceService;
use Illuminate\Contracts\View\View;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

/**
 * Cấu hình bảo mật của tổ chức (GĐ8 — hạng mục 8.5).
 *
 * Quyền: `organization.security.manage`.
*/
class OrganizationSecurityController extends Controller
{
    use RedirectsToSettingsHub;

    public function __construct(
        protected OrganizationSecurityService $security,
        protected LoginDeviceService $loginDevices,
    ) {}

    public function edit(Request $request): View
    {
        $organization = $this->organization($request);

        $recentAttempts = UserLoginAttempt::query()
            ->where('organization_id', $organization->getKey())
            ->orderByDesc('created_at')
            ->limit(20)
            ->get();

        return view('organization.security.edit', [
            'organization' => $organization,
            'recentAttempts' => $recentAttempts,
            // Chống gian lận: giới hạn số thiết bị đăng nhập đồng thời.
            'singleDeviceLogin' => $this->loginDevices->singleDeviceEnabled($organization),
            'maxLoginDevices' => $this->loginDevices->maxDevices($organization),
            'activeDevices' => $this->loginDevices->devicesFor($request->user())->take(50),
        ]);
    }

    public function update(Request $request): RedirectResponse
    {
        $organization = $this->organization($request);

        $data = $request->validate([
            'max_login_sessions' => ['nullable', 'integer', 'min:0', 'max:100'],
            'max_failed_logins' => ['nullable', 'integer', 'min:0', 'max:20'],
            'lockout_minutes' => ['nullable', 'integer', 'min:1', 'max:1440'],
        ], [
            'max_failed_logins.max' => 'Tối đa 20 lần thử sai.',
            'lockout_minutes.max' => 'Thời gian khoá tối đa 1440 phút (1 ngày).',
        ]);

        $organization->forceFill([
            'max_login_sessions' => (int) ($data['max_login_sessions'] ?? 0),
            'max_failed_logins' => (int) ($data['max_failed_logins'] ?? 0),
            'lockout_minutes' => (int) ($data['lockout_minutes'] ?? 15),
        ])->save();

        return $this->redirectAfterSave(
            $request,
            'organization.security.edit',
            [],
            'Đã lưu cấu hình bảo mật.'
        );
    }

    protected function organization(Request $request): Organization
    {
        $organization = $request->attributes->get('organization');

        abort_if($organization === null, 404);

        return $organization;
    }
}

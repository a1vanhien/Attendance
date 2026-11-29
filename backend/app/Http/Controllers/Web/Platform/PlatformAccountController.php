<?php

namespace App\Http\Controllers\Web\Platform;

use App\Http\Controllers\Controller;
use App\Models\ActivityLog;
use App\Models\Organization;
use App\Models\User;
use App\Services\Organization\OrganizationAccountService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

/**
 * Super Admin — quản lý tài khoản quản trị của các tổ chức.
 *
 * Cho phép gửi link đặt lại mật khẩu hoặc đặt lại trực tiếp cho tài khoản
 * quản trị (chủ tổ chức, quản trị viên) của bất kỳ tổ chức nào. Hành động
 * luôn được ghi vào nhật ký hoạt động.
 */
class PlatformAccountController extends Controller
{
    public function __construct(
        protected OrganizationAccountService $accounts,
    ) {}

    /**
     * Gửi link đặt lại mật khẩu cho tài khoản quản trị của tổ chức.
     */
    public function sendResetLink(Request $request, Organization $organization, User $user): RedirectResponse
    {
        abort_unless((int) $user->organization_id === (int) $organization->getKey(), 404);

        if (! $this->accounts->isOrganizationAccount($user)) {
            return back()->with('error', 'Chỉ có thể đặt lại mật khẩu cho tài khoản quản trị của tổ chức.');
        }

        $sent = $this->accounts->sendResetLink($user, $organization, $request->user());

        if (! $sent) {
            return back()->with('error', 'Không thể gửi link đặt lại mật khẩu tới email này.');
        }

        $this->log($request, $organization, 'organization.account.reset-link', 'Gửi link đặt lại mật khẩu cho '.$user->email);

        return back()->with('status', 'Đã gửi link đặt lại mật khẩu tới '.$user->email.'.');
    }

    /**
     * Đặt lại mật khẩu trực tiếp (khôi phục khẩn cấp).
     */
    public function resetPassword(Request $request, Organization $organization, User $user): RedirectResponse
    {
        abort_unless((int) $user->organization_id === (int) $organization->getKey(), 404);

        if (! $this->accounts->isOrganizationAccount($user)) {
            return back()->with('error', 'Chỉ có thể đặt lại mật khẩu cho tài khoản quản trị của tổ chức.');
        }

        $data = $request->validate([
            'password' => ['required', 'string', 'min:8', 'max:255', 'confirmed'],
        ], [
            'password.min' => 'Mật khẩu mới phải có ít nhất 8 ký tự.',
            'password.confirmed' => 'Xác nhận mật khẩu không khớp.',
        ]);

        $result = $this->accounts->resetPassword(
            $user,
            $organization,
            $data['password'],
            $request->user(),
        );

        if (! $result['ok']) {
            return back()->with('error', $result['message']);
        }

        $this->log($request, $organization, 'organization.account.reset-password', 'Đặt lại mật khẩu cho '.$user->email);

        return back()->with('status', $result['message']);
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

<?php

namespace App\Http\Controllers\Web;

use App\Http\Controllers\Controller;
use App\Models\Organization;
use App\Services\Organization\MfaService;
use App\Services\Organization\OrganizationSecurityService;
use Illuminate\Contracts\View\View;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;

/**
 * Xác thực 2 yếu tố (TOTP) — GĐ8 hạng mục 8.5.
 *
 * Luồng:
 *  - `GET  /mfa/setup`     : hiển thị secret + QR, người dùng nhập mã để xác nhận.
 *  - `POST /mfa/setup`     : xác minh mã, bật MFA, đánh dấu phiên đã xác minh.
 *  - `POST /mfa/verify`    : xác minh mã ở lần đăng nhập thứ hai.
 *  - `POST /mfa/disable`   : tắt MFA (yêu cầu quyền `organization.security.manage`).
 */
class MfaController extends Controller
{
    public function __construct(
        protected MfaService $mfa,
        protected OrganizationSecurityService $security,
    ) {}

    /**
     * Trang thiết lập MFA — hiển thị secret chưa lưu (chỉ tồn tại trong session).
     */
    public function setup(Request $request): View|RedirectResponse
    {
        $user = $request->user();

        if ($user === null) {
            return redirect()->route('login');
        }

        if ($this->security->mfaEnabled($user)) {
            return redirect()->route('dashboard')->with('status', 'Tài khoản đã bật xác thực 2 yếu tố.');
        }

        $secret = $request->session()->get('mfa_setup_secret');

        if (! is_string($secret) || $secret === '') {
            $secret = $this->mfa->generateSecret();
            $request->session()->put('mfa_setup_secret', $secret);
        }

        $organization = $user->organization;

        return view('auth.mfa-setup', [
            'secret' => $secret,
            'uri' => $this->mfa->provisioningUri(
                $secret,
                (string) $user->email,
                $organization?->name ?? (string) config('app.name')
            ),
        ]);
    }

    /**
     * Xác nhận mã OTP & bật MFA.
     */
    public function confirm(Request $request): RedirectResponse
    {
        $request->validate([
            'code' => ['required', 'string', 'min:6', 'max:6'],
        ]);

        $user = $request->user();
        $secret = $request->session()->get('mfa_setup_secret');

        if ($user === null || ! is_string($secret) || $secret === '') {
            return redirect()->route('mfa.setup');
        }

        if (! $this->mfa->verify($secret, (string) $request->input('code'))) {
            throw ValidationException::withMessages([
                'code' => 'Mã xác thực không đúng hoặc đã hết hạn.',
            ]);
        }

        $user->forceFill([
            'mfa_secret' => $secret,
            'mfa_enabled_at' => now(),
        ])->save();

        $request->session()->forget('mfa_setup_secret');
        $this->security->markMfaVerified($request);

        return redirect()->route('dashboard')->with('status', 'Đã bật xác thực 2 yếu tố.');
    }

    /**
     * Xác minh mã OTP khi đăng nhập (bước thứ hai).
     */
    public function verify(Request $request): RedirectResponse
    {
        $request->validate([
            'code' => ['required', 'string', 'min:6', 'max:6'],
        ]);

        $user = $request->user();

        if ($user === null || ! $this->security->mfaEnabled($user)) {
            return redirect()->route('dashboard');
        }

        if (! $this->mfa->verify((string) $user->mfa_secret, (string) $request->input('code'))) {
            throw ValidationException::withMessages([
                'code' => 'Mã xác thực không đúng hoặc đã hết hạn.',
            ]);
        }

        $this->security->markMfaVerified($request);
        $request->session()->forget('mfa_required');

        if ($user->is_platform_admin) {
            return redirect()->route('platform.organizations.index');
        }

        return redirect()->route('dashboard');
    }

    /**
     * Tắt MFA — chỉ quản trị viên tổ chức hoặc chủ tổ chức.
     */
    public function disable(Request $request): RedirectResponse
    {
        $user = $request->user();

        if ($user === null) {
            return redirect()->route('login');
        }

        $organization = $user->organization;

        $canDisable = $user->is_platform_admin
            || ($organization !== null && $user->can('organization.security.manage'));

        abort_unless($canDisable, 403);

        $user->forceFill([
            'mfa_secret' => null,
            'mfa_enabled_at' => null,
        ])->save();

        return redirect()
            ->route('organization.security.edit')
            ->with('status', 'Đã tắt xác thực 2 yếu tố.');
    }
}

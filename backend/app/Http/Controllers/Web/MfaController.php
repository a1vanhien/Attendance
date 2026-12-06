<?php

namespace App\Http\Controllers\Web;

use App\Http\Controllers\Controller;
use App\Models\Organization;
use App\Models\User;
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
 * - `GET  /mfa/setup`     : hiển thị secret + QR, người dùng nhập mã để xác nhận.
 * - `POST /mfa/setup`     : xác minh mã, bật MFA, đánh dấu phiên đã xác minh.
 * - `GET  /mfa/verify`    : nhập mã OTP ở lần đăng nhập thứ hai.
 * - `POST /mfa/verify`    : xác minh mã OTP.
 * - `POST /mfa/disable`   : tắt MFA (yêu cầu quyền `organization.security.manage`).
 *
 * RESET 2FA (quản trị):
 * - `POST /mfa/reset/{user}` : chủ tổ chức / super admin xoá MFA của tài
 * khoản cấp dưới. Tài khoản đó sẽ phải thiết lập lại MFA ở lần đăng
 * nhập kế tiếp.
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
            // Đã thiết lập lại xong -> xoá cờ "cần thiết lập lại".
            'mfa_reset_at' => null,
        ])->save();

        $request->session()->forget('mfa_setup_secret');
        $this->security->markMfaVerified($request);

        return redirect()->route('dashboard')->with('status', 'Đã bật xác thực 2 yếu tố.');
    }

    /**
     * Trang nhập mã OTP — bước thứ hai khi đăng nhập.
     *
     * Hiển thị cho mọi tài khoản ĐÃ bật MFA, kể cả khi tổ chức không bắt
     * buộc (`mfa_required` tắt). Nguyên tắc: đã bật 2FA thì lần đăng nhập sau
     * PHẢI xác minh, nếu không thì 2FA chỉ là hình thức.
    */
    public function showVerify(Request $request): View|RedirectResponse
    {
        $user = $request->user();

        if ($user === null) {
            return redirect()->route('login');
        }

        // Chưa bật MFA -> cho qua (thành viên TỰ bật nếu muốn).
        if (! $this->security->mfaEnabled($user)) {
            return redirect()->route('dashboard');
        }

        // Đã xác minh rồi -> không cần hỏi lại.
        if ($this->security->mfaVerified($request)) {
            return redirect()->route('dashboard');
        }

        return view('auth.mfa-verify', [
            'email' => $user->email,
            // Tài khoản bị quản trị reset -> cần thiết lập lại MFA.
            'mustReenroll' => $this->security->mfaResetRequired($user),
        ]);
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
        $request->session()->forget('mfa_reset_required');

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
            'mfa_reset_at' => null,
        ])->save();

        return redirect()
            ->route('organization.security.edit')
            ->with('status', 'Đã tắt xác thực 2 yếu tố.');
    }

    /**
     * RESET 2FA cho tài khoản cấp dưới.
     *
     * Ai được quyền:
     * - Super Admin nền tảng (reset cho bất kỳ tài khoản nào).
     * - Chủ tổ chức / quản trị viên có quyền `organization.security.manage`
     * (reset cho tài khoản THUỘC TỔ CHỨC của họ, không reset được cho
     * chính mình qua đường này — dùng `mfa.disable`).
     *
     * Hậu quả: tài khoản bị reset sẽ phải thiết lập lại ứng dụng xác thực
     * ở lần đăng nhập kế tiếp (nếu tổ chức bắt buộc 2FA thì bắt buộc phải
     * thiết lập; nếu không bắt buộc thì có thể bỏ qua nhưng sẽ được nhắc).
    */
    public function reset(Request $request, User $user): RedirectResponse
    {
        $actor = $request->user();

        abort_if($actor === null, 401);

        abort_unless($this->canResetMfa($actor, $user), 403);

        $user->forceFill([
            'mfa_secret' => null,
            'mfa_enabled_at' => null,
            'mfa_reset_at' => now(),
        ])->save();

        // Ghi nhận lịch sử đăng nhập bị chặn để quản trị đối chiếu.
        $this->security->recordAttempt(
            (string) $user->email,
            \App\Models\UserLoginAttempt::RESULT_BLOCKED,
            $user,
            $user->organization,
            $request,
            'Quản trị viên reset xác thực 2 yếu tố.'
        );

        return back()->with(
            'status',
            'Đã reset xác thực 2 yếu tố cho '.$user->email
            .'. Tài khoản sẽ phải thiết lập lại ứng dụng xác thực ở lần đăng nhập kế tiếp.'
        );
    }

    /**
     * Quyền reset MFA của một tài khoản.
    */
    protected function canResetMfa(User $actor, User $target): bool
    {
        // Super Admin nền tảng -> reset được cho tất cả.
        if ($actor->is_platform_admin) {
            return true;
        }

        // Không được reset cho chính mình qua đường này.
        if ((int) $actor->getKey() === (int) $target->getKey()) {
            return false;
        }

        // Phải thuộc cùng tổ chức.
        if ($actor->organization_id === null
            || (int) $actor->organization_id !== (int) $target->organization_id) {
            return false;
        }

        // Phải có quyền quản lý bảo mật.
        return $actor->can('organization.security.manage');
    }
}

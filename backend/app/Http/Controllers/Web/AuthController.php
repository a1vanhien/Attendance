<?php

namespace App\Http\Controllers\Web;

use App\Http\Controllers\Controller;
use App\Models\User;
use App\Models\UserLoginAttempt;
use App\Services\Organization\OrganizationSecurityService;
use App\Support\PostLoginRedirect;
use Illuminate\Contracts\View\View;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Validation\ValidationException;

/**
 * Đăng nhập / đăng xuất (GĐ8 — hạng mục 8.5: khoá tài khoản, IP whitelist).
 */
class AuthController extends Controller
{
    public function __construct(
        protected OrganizationSecurityService $security,
        protected PostLoginRedirect $redirects,
    ) {}

    public function showLogin(): View|RedirectResponse
    {
        if (Auth::check()) {
            return redirect()->route('dashboard');
        }

        return view('auth.login');
    }

    /**
     * Trang đăng nhập riêng cho sinh viên / học viên.
     *
     * Đây là lối vào trực tiếp tới cổng thành viên: sau khi đăng nhập thành
     * công, người dùng được đưa thẳng tới `/member` thay vì dashboard quản
     * trị của tổ chức.
     */
    public function showMemberLogin(): View|RedirectResponse
    {
        if (Auth::check()) {
            return redirect()->route('member.portal.index');
        }

        return view('auth.login-member');
    }

    public function login(Request $request): RedirectResponse
    {
        return $this->authenticate($request, null, true);
    }

    /**
     * Đăng nhập từ trang đăng nhập của cổng thành viên.
     */
    public function memberLogin(Request $request): RedirectResponse
    {
        return $this->authenticate($request, 'member.portal.index', false);
    }

    /**
     * Xác thực tài khoản.
     *
     * @param  string|null  $preferredRoute  Route đích ưu tiên (cổng thành
     *                                       viên khi đăng nhập từ trang
     *                                       `/member/login`).
     * @param  bool  $useIntended  Có tôn trọng URL người dùng định tới trước
     *                             khi bị chuyển hướng tới trang đăng nhập hay
     *                             không.
     */
    protected function authenticate(Request $request, ?string $preferredRoute, bool $useIntended): RedirectResponse
    {
        $credentials = $request->validate([
            'email' => ['required', 'email'],
            'password' => ['required', 'string'],
        ]);

        $email = strtolower((string) $credentials['email']);
        $user = User::query()->where('email', $email)->first();

        // 1. Kiểm tra khoá tài khoản trước khi xác thực mật khẩu.
        if ($user !== null && $this->security->isLocked($user)) {
            $this->security->recordAttempt(
                $email,
                UserLoginAttempt::RESULT_BLOCKED,
                $user,
                $user->organization,
                $request,
                'Tài khoản đang bị khoá tạm thời.'
            );

            throw ValidationException::withMessages([
                'email' => 'Tài khoản đang bị khoá. Vui lòng thử lại sau '.$user->lockRemainingMinutes().' phút.',
            ]);
        }

        // 2. Kiểm tra IP whitelist của tổ chức (nếu xác định được tổ chức).
        $organization = $user?->organization;

        if ($organization !== null && ! $this->security->ipAllowed($organization->ip_whitelist, (string) $request->ip())) {
            $this->security->recordAttempt(
                $email,
                UserLoginAttempt::RESULT_BLOCKED,
                $user,
                $organization,
                $request,
                'IP không nằm trong danh sách được phép.'
            );

            throw ValidationException::withMessages([
                'email' => 'Địa chỉ IP của bạn không được phép đăng nhập vào hệ thống này.',
            ]);
        }

        // 3. Xác thực mật khẩu.
        if (! Auth::attempt($credentials, $request->boolean('remember'))) {
            if ($user !== null) {
                $locked = $this->security->registerFailure($user);

                $this->security->recordAttempt(
                    $email,
                    UserLoginAttempt::RESULT_FAILURE,
                    $user,
                    $organization,
                    $request,
                    $locked ? 'Đạt ngưỡng — tài khoản bị khoá.' : 'Sai mật khẩu.'
                );

                if ($locked) {
                    throw ValidationException::withMessages([
                        'email' => 'Bạn đã nhập sai mật khẩu quá nhiều lần. Tài khoản đã bị khoá tạm thời.',
                    ]);
                }
            } else {
                $this->security->recordAttempt(
                    $email,
                    UserLoginAttempt::RESULT_FAILURE,
                    null,
                    null,
                    $request,
                    'Email không tồn tại.'
                );
            }

            throw ValidationException::withMessages([
                'email' => 'Thông tin đăng nhập không chính xác.',
            ]);
        }

        // 4. Đăng nhập thành công — xoá bộ đếm lần sai & ghi nhật phiên.
        $this->security->registerSuccess($user);

        $request->session()->regenerate();

        $user->forceFill(['last_login_at' => now()])->save();

        $this->security->recordAttempt(
            $email,
            UserLoginAttempt::RESULT_SUCCESS,
            $user,
            $organization,
            $request
        );

        // 5. MFA bắt buộc theo cấu hình tổ chức.
        if ($organization !== null
            && $this->security->mfaRequired($organization)
            && ! $this->security->mfaEnabled($user)) {
            $request->session()->put('mfa_required', true);

            return redirect()->route('mfa.setup');
        }

        // 6. Định tuyến theo vai trò.
        //
        // Super Admin nền tảng -> khu vực quản trị nền tảng.
        // Sinh viên / học viên (chỉ có quyền cổng thành viên) -> cổng thành viên.
        // Còn lại -> dashboard của tổ chức.
        $target = route($this->redirects->for($user, $preferredRoute));

        return $useIntended
            ? redirect()->intended($target)
            : redirect($target);
    }

    public function logout(Request $request): RedirectResponse
    {
        Auth::logout();
        $request->session()->invalidate();
        $request->session()->regenerateToken();

        return redirect()->route('login');
    }
}

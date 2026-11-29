<?php

namespace App\Http\Controllers\Web;

use App\Http\Controllers\Controller;
use App\Services\Organization\OrganizationSecurityService;
use App\Support\PostLoginRedirect;
use Illuminate\Contracts\View\View;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Hash;
use Illuminate\Validation\ValidationException;

/**
 * Đổi mật khẩu BẮT BUỘC cho tài khoản được quản trị viên đặt lại.
 *
 * Luồng: quản trị viên đặt lại mật khẩu -> cờ `must_change_password` được
 * bật -> người dùng bị chuyển hướng tới trang này và buộc phải đặt mật
 * khẩu mới trước khi dùng được bất kỳ chức năng nào.
 *
 * PHÂN BIỆT HAI LUỒNG:
 *  - `password.change` (controller này) — luồng BẮT BUỘC, chỉ dùng được
 *    khi `must_change_password = true`. Không vào được nếu cờ đang tắt.
 *  - `account.password.update` (AccountSettingsController) — luồng TỰ DO,
 *    người dùng chủ động đổi mật khẩu bất cứ lúc nào trong "Hồ sơ của tôi".
 */
class PasswordChangeController extends Controller
{
    public function __construct(
        protected PostLoginRedirect $redirects,
        protected OrganizationSecurityService $security,
    ) {}

    public function show(Request $request): View|RedirectResponse
    {
        $user = $request->user();

        if ($user === null) {
            return redirect()->route('login');
        }

        if (! $user->must_change_password) {
            // Không phải luồng bắt buộc -> chuyển sang trang Hồ sơ của tôi
            // (nơi có luồng đổi mật khẩu tự do) thay vì về trang chủ.
            return redirect()->route('account.settings')->withFragment('security');
        }

        return view('auth.change-password');
    }

    public function store(Request $request): RedirectResponse
    {
        $user = $request->user();

        if ($user === null) {
            return redirect()->route('login');
        }

        // Luồng bắt buộc: nếu cờ đã tắt thì chuyển sang luồng tự do.
        if (! $user->must_change_password) {
            return redirect()->route('account.settings')->withFragment('security');
        }

        $data = $request->validate([
            'current_password' => ['required', 'string'],
            'password' => ['required', 'string', 'min:8', 'max:255', 'confirmed'],
        ], [
            'current_password.required' => 'Vui lòng nhập mật khẩu hiện tại.',
            'password.min' => 'Mật khẩu mới phải có ít nhất 8 ký tự.',
            'password.confirmed' => 'Xác nhận mật khẩu không khớp.',
        ]);

        if (! Hash::check($data['current_password'], $user->password)) {
            throw ValidationException::withMessages([
                'current_password' => 'Mật khẩu hiện tại không đúng.',
            ]);
        }

        $user->forceFill([
            'password' => Hash::make($data['password']),
            'must_change_password' => false,
            'password_changed_at' => now(),
        ])->save();

        // Ghi nhận đăng nhập thành công sau khi đổi mật khẩu.
        $this->security->registerSuccess($user);

        return redirect()
            ->route($this->redirects->for($user))
            ->with('status', 'Đã đổi mật khẩu thành công.');
    }
}

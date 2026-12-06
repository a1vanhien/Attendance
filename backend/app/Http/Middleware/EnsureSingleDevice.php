<?php

namespace App\Http\Middleware;

use App\Services\Security\LoginDeviceService;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Symfony\Component\HttpFoundation\Response;

/**
 * Chống gian lận: chỉ cho một thiết bị đăng nhập.
 *
 * Khi tổ chức bật chính sách "một thiết bị", nếu tài khoản đăng nhập ở một
 * thiết bị khác thì phiên hiện tại bị vô hiệu. Middleware này phát hiện điều
 * đó và đẩy người dùng ra khỏi hệ thống kèm thông báo rõ ràng.
 *
 * Cách phát hiện: mỗi thiết bị có `device_id` (cookie) + `device_hash`
 * (fingerprint trình duyệt). Khi có phiên đăng nhập mới ở thiết bị khác,
 * các thiết bị cũ bị đánh dấu là đã bị thay thế -> phiên của chúng không
 * còn hợp lệ.
 */
class EnsureSingleDevice
{
    /**
     * Route được miễn trừ (để người dùng biết chuyện gì xảy ra và đăng nhập
     * lại được).
     *
     * @var array<int, string>
     */
    protected const EXEMPT_ROUTES = [
        'login',
        'login.member',
        'logout',
        'password.request',
        'password.email',
    ];

    public function __construct(
        protected LoginDeviceService $devices,
    ) {}

    public function handle(Request $request, Closure $next): Response
    {
        $user = $request->user();

        if ($user === null) {
            return $next($request);
        }

        if ($request->routeIs(...self::EXEMPT_ROUTES)) {
            return $next($request);
        }

        $organization = $user->organization;

        // Không áp dụng cho super admin nền tảng hoặc tài khoản không thuộc
        // tổ chức nào.
        if ($organization === null) {
            return $next($request);
        }

        $limit = $this->devices->maxDevices($organization);

        if ($this->devices->singleDeviceEnabled($organization)) {
            $limit = max(1, $limit);
        }

        if ($limit <= 0) {
            return $next($request);
        }

        $deviceId = $request->cookie(LoginDeviceService::COOKIE);

        if (! is_string($deviceId) || $deviceId === '') {
            // Chưa có cookie thiết bị (phiên cũ từ trước khi bật chính sách)
            // -> không chặn để tránh đẩy ra nhầm.
            return $next($request);
        }

        // Thiết bị này còn hợp lệ không?
        $known = $this->devices->devicesFor($user)
            ->contains(fn ($device): bool => $device->device_id === $deviceId);

        if ($known) {
            return $next($request);
        }

        // Phiên này không còn gắn với thiết bị đã biết -> tài khoản đã đăng
        // nhập ở nơi khác. Đẩy ra.
        Auth::logout();

        $request->session()->invalidate();
        $request->session()->regenerateToken();

        $message = 'Tài khoản của bạn đã được đăng nhập trên một thiết bị khác. '
            .'Vì lý do tránh gian lận, phiên này đã kết thúc. '
            .'Vui lòng đăng nhập lại trên thiết bị bạn đang dùng.';

        if ($request->expectsJson()) {
            return response()->json([
                'success' => false,
                'message' => $message,
                'code' => 'DEVICE_REPLACED',
            ], 409);
        }

        return redirect()->route('login')->withErrors([
            'email' => $message,
        ]);
    }
}

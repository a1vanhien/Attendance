<?php

use App\Http\Controllers\HealthController;
use App\Http\Controllers\Web\AccountSettingsController;
use App\Http\Controllers\Web\AvatarController;
use App\Http\Controllers\Web\AuthController;
use App\Http\Controllers\Web\DashboardController;
use App\Http\Controllers\Web\HomeController;
use App\Http\Controllers\Web\LandingPostController;
use App\Http\Controllers\Web\MfaController;
use App\Http\Controllers\Web\NotificationBadgeController;
use App\Http\Controllers\Web\NotificationInboxController;
use App\Http\Controllers\Web\PasswordChangeController;
use App\Http\Controllers\Web\PasswordResetController;
use App\Http\Controllers\Web\Payment\PaymentWebhookController;
use App\Http\Controllers\Web\RegisterController;
use Illuminate\Support\Facades\Route;

/*
|--------------------------------------------------------------------------
| Web Routes
|--------------------------------------------------------------------------
|
| Giai đoạn 0–1: layout, đăng nhập, đăng ký tổ chức, đặt lại mật khẩu và
| dashboard khung. Các route nghiệp vụ sẽ được bổ sung theo từng phân hệ
| (docs/roadmap.md).
|
*/

Route::middleware('guest')->group(function () {
    Route::get('/login', [AuthController::class, 'showLogin'])->name('login');
    Route::post('/login', [AuthController::class, 'login'])
        ->middleware('throttle:login')
        ->name('login.attempt');

    // Trang đăng nhập riêng cho sinh viên / học viên (cổng thành viên).
    Route::get('/member/login', [AuthController::class, 'showMemberLogin'])->name('login.member');
    Route::post('/member/login', [AuthController::class, 'memberLogin'])
        ->middleware('throttle:login')
        ->name('login.member.attempt');

    Route::get('/register', [RegisterController::class, 'show'])->name('register');
    Route::post('/register', [RegisterController::class, 'store'])->name('register.store');
    Route::get('/register/pending', [RegisterController::class, 'pending'])->name('register.pending');

    Route::get('/forgot-password', [PasswordResetController::class, 'showRequestForm'])->name('password.request');
    Route::post('/forgot-password', [PasswordResetController::class, 'sendResetLink'])->name('password.email');
    Route::get('/reset-password/{token}', [PasswordResetController::class, 'showResetForm'])->name('password.reset');
    Route::post('/reset-password', [PasswordResetController::class, 'reset'])->name('password.update');
});

Route::middleware(['auth', 'mfa'])->group(function () {
    Route::post('/logout', [AuthController::class, 'logout'])->name('logout');

    // Đổi mật khẩu bắt buộc (khi quản trị viên đặt lại mật khẩu) — GĐ9 bổ sung
    Route::get('/change-password', [PasswordChangeController::class, 'show'])->name('password.change');
    Route::post('/change-password', [PasswordChangeController::class, 'store'])->name('password.change.store');

    /*
    |--------------------------------------------------------------------------
    | Hồ sơ cá nhân (mọi vai trò)
    |--------------------------------------------------------------------------
    |
    | Không yêu cầu permission riêng — chỉ cần đã đăng nhập:
    |   - Ảnh đại diện (upload thủ công hoặc ảnh khuôn mặt đã đăng ký)
    |   - Thông tin cá nhân (họ tên, số điện thoại)
    |   - Đổi mật khẩu tự do (luồng riêng, KHÔNG phải luồng bắt buộc)
    |
    */
    Route::get('/account/settings', [AccountSettingsController::class, 'index'])->name('account.settings');
    Route::put('/account/settings/profile', [AccountSettingsController::class, 'updateProfile'])->name('account.settings.profile');
    Route::post('/account/settings/password', [AccountSettingsController::class, 'updatePassword'])->name('account.password.update');
    Route::post('/account/settings/avatar', [AccountSettingsController::class, 'updateAvatar'])->name('account.avatar.store');
    Route::delete('/account/settings/avatar', [AccountSettingsController::class, 'destroyAvatar'])->name('account.avatar.destroy');

    // Phục vụ ảnh đại diện của chính người đang đăng nhập (disk private).
    Route::get('/account/avatar', [AvatarController::class, 'show'])->name('account.avatar');
});

/*
|--------------------------------------------------------------------------
| Xác thực 2 yếu tố (GĐ8 — hạng mục 8.5)
|--------------------------------------------------------------------------
|
| Các route này được miễn trừ khỏi middleware `mfa` để người dùng có thể
| thiết lập / xác minh mã OTP khi tổ chức bật bắt buộc 2FA.
|
*/

Route::middleware('auth')->group(function () {
    Route::get('/mfa/setup', [MfaController::class, 'setup'])->name('mfa.setup');
    Route::post('/mfa/setup', [MfaController::class, 'confirm'])->name('mfa.confirm');
    Route::get('/mfa/verify', [MfaController::class, 'showVerify'])->name('mfa.verify');
    Route::post('/mfa/verify', [MfaController::class, 'verify'])->name('mfa.verify.submit');
    Route::post('/mfa/disable', [MfaController::class, 'disable'])->name('mfa.disable');

    // RESET 2FA cho tài khoản cấp dưới.
    //
    // Quyền được kiểm tra trong controller (`MfaController::canResetMfa`):
    //  - Super Admin nền tảng -> reset được cho mọi tài khoản.
    //  - Chủ tổ chức / quản trị có `organization.security.manage` -> reset
    //    được cho tài khoản thuộc tổ chức của họ.
    Route::post('/mfa/reset/{user}', [MfaController::class, 'reset'])
        ->name('mfa.reset');
});

/*
|--------------------------------------------------------------------------
| Xác thực kênh realtime
|--------------------------------------------------------------------------
|
| Endpoint `/broadcasting/auth` được Laravel tự đăng ký khi có
| `routes/channels.php`. Route này phục vụ việc xác thực người dùng khi
| subscribe kênh private qua WebSocket (GĐ5).
|
*/

/*
|--------------------------------------------------------------------------
| Trang chủ công khai & khu vực tổ chức (tenant)
|--------------------------------------------------------------------------
|
| `/` là trang chủ CÔNG KHAI: khách chưa đăng nhập thấy trang giới thiệu
| với các lối vào (đăng nhập, đăng ký tổ chức, cổng thành viên). Người đã
| đăng nhập được chuyển thẳng tới khu vực làm việc của vai trò tương ứng.
|
| Mọi trang sau đăng nhập đều đi qua middleware tenant: tổ chức được xác
| định từ đường dẫn (/org/{slug}) hoặc từ tài khoản người dùng.
|
*/

Route::get('/', HomeController::class)->name('home');

// Trang chi tiết bài viết trên trang chủ (CÔNG KHAI).
Route::get('/bai-viet/{slug}', [LandingPostController::class, 'show'])->name('landing.post.show');

Route::middleware(['auth', 'mfa'])->group(function () {
    // Badge & danh sách nhanh thông báo (GĐ9 — bổ sung)
    Route::get('/notifications/unread-count', [NotificationBadgeController::class, 'unread'])->name('notifications.unread-count');
    Route::get('/notifications/recent', [NotificationBadgeController::class, 'recent'])->name('notifications.recent');

    // Hộp thư thông báo dùng chung cho mọi vai trò (GĐ9 — bổ sung)
    Route::get('/notifications', [NotificationInboxController::class, 'index'])->name('notifications.index');
    Route::post('/notifications/read-all', [NotificationInboxController::class, 'markAllAsRead'])->name('notifications.read-all');
    Route::post('/notifications/{notification}/read', [NotificationInboxController::class, 'markAsRead'])->name('notifications.read');
});

Route::middleware(['auth', 'tenant', 'mfa'])->group(function () {
    Route::get('/dashboard', DashboardController::class)->name('dashboard');

    Route::prefix(config('tenant.path_prefix', 'org'))
        ->group(function () {
            Route::get('/', DashboardController::class)->name('tenant.dashboard');
            Route::get('/{slug}', DashboardController::class)->name('tenant.dashboard.slug');
        });
});

/*
|--------------------------------------------------------------------------
| PWA (GĐ6 — hạng mục 6.7)
|--------------------------------------------------------------------------
|
| Manifest & trang offline là tài nguyên tĩnh, công khai để service worker
| và trình duyệt tải được trước khi người dùng đăng nhập.
|
*/

Route::get('/manifest.webmanifest', function () {
    return response()
        ->file(public_path('manifest.webmanifest'), [
            'Content-Type' => 'application/manifest+json',
            'Cache-Control' => 'public, max-age=3600',
        ]);
})->name('pwa.manifest');

Route::get('/offline', function () {
    return view('offline');
})->name('pwa.offline');

/*
|--------------------------------------------------------------------------
| Webhook thanh toán (MoMo / ZaloPay)
|--------------------------------------------------------------------------
|
| Cổng thanh toán gọi trực tiếp từ server bên ngoài → route nằm NGOÀI
| middleware `auth`. Đã được miễn CSRF trong `bootstrap/app.php`.
|
| Bảo mật dựa trên xác thực chữ ký HMAC-SHA256 do cổng gửi kèm, cộng
| với đối soát `amount` + `order_id` trước khi kích hoạt gói.
|
*/

Route::post('/payment/webhook/{gateway}', [PaymentWebhookController::class, 'handle'])
    ->where('gateway', 'momo|zalopay')
    ->name('payment.webhook');

/*
|--------------------------------------------------------------------------
| Health check & monitoring (GĐ9 — hạng mục 9.8)
|--------------------------------------------------------------------------
|
| Các endpoint này KHÔNG yêu cầu đăng nhập để load balancer / orchestrator
| (Kubernetes, Docker Swarm, Nginx upstream) gọi được.
|
|   /livez  — liveness: tiến trình còn sống. KHÔNG gọi dependency.
|   /readyz — readiness: sẵn sàng nhận traffic (DB + cache).
|   /healthz — kiểm tra đầy đủ (DB, cache, queue, disk, AI service).
|   /metrics — chỉ số vận hành (JSON hoặc Prometheus text).
|
*/

Route::prefix('ops')->group(function (): void {
    Route::get('/livez', [HealthController::class, 'live'])->name('ops.livez');
    Route::get('/readyz', [HealthController::class, 'ready'])->name('ops.readyz');
    Route::get('/healthz', [HealthController::class, 'health'])->name('ops.healthz');
    Route::get('/metrics', [HealthController::class, 'metrics'])->name('ops.metrics');
});

/*
|--------------------------------------------------------------------------
| Khu vực quản trị nền tảng
|--------------------------------------------------------------------------
*/

require __DIR__.'/platform.php';

/*
|--------------------------------------------------------------------------
| Cổng thành viên & duyệt điều chỉnh (GĐ6)
|--------------------------------------------------------------------------
*/

require __DIR__.'/member.php';

/*
|--------------------------------------------------------------------------
| Khu vực quản trị tổ chức (RBAC, cơ cấu, thành viên)
|--------------------------------------------------------------------------
*/

require __DIR__.'/organization.php';

/*
|--------------------------------------------------------------------------
| Báo cáo & xuất Excel (GĐ7)
|--------------------------------------------------------------------------
*/

require __DIR__.'/reports.php';

<?php

use App\Exceptions\QuotaExceededException;
use App\Exceptions\SubscriptionExpiredException;
use App\Exceptions\TenantMismatchException;
use App\Http\Middleware\CheckAnyPermission;
use App\Http\Middleware\CheckPermission;
use App\Http\Middleware\CheckSubscriptionQuota;
use App\Http\Middleware\EnsureApiTenantContext;
use App\Http\Middleware\EnsureMfaVerified;
use App\Http\Middleware\EnsureOrganizationActive;
use App\Http\Middleware\EnsurePasswordChanged;
use App\Http\Middleware\EnsurePlatformAdmin;
use App\Http\Middleware\EnsureSingleDevice;
use App\Http\Middleware\EnsureTenantContext;
use App\Http\Middleware\ForceJsonResponse;
use App\Http\Middleware\LogActivity;
use App\Http\Middleware\SecurityHeaders;
use Illuminate\Auth\Middleware\Authorize;
use Illuminate\Contracts\Auth\Middleware\AuthenticatesRequests;
use Illuminate\Contracts\Session\Middleware\AuthenticatesSessions;
use Illuminate\Cookie\Middleware\AddQueuedCookiesToResponse;
use Illuminate\Cookie\Middleware\EncryptCookies;
use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;
use Illuminate\Foundation\Http\Middleware\HandlePrecognitiveRequests;
use Illuminate\Routing\Middleware\SubstituteBindings;
use Illuminate\Routing\Middleware\ThrottleRequests;
use Illuminate\Routing\Middleware\ThrottleRequestsWithRedis;
use Illuminate\Session\Middleware\StartSession;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;
use Illuminate\View\Middleware\ShareErrorsFromSession;

return Application::configure(basePath: dirname(__DIR__))
    ->withRouting(
        web: __DIR__.'/../routes/web.php',
        api: __DIR__.'/../routes/api.php',
        commands: __DIR__.'/../routes/console.php',
        channels: __DIR__.'/../routes/channels.php',
        health: '/up',
    )
    ->withMiddleware(function (Middleware $middleware): void {
        // GĐ8 — hạng mục 8.8: gắn HTTP security headers & CSP cho mọi response.
        $middleware->web(append: [
            SecurityHeaders::class,
        ]);

        /*
        |--------------------------------------------------------------------------
        | Trust proxies (bắt buộc khi chạy sau reverse proxy)
        |--------------------------------------------------------------------------
        |
        | App chạy sau 2 lớp proxy:
        |   Client -> nginx host (:443) -> sap_nginx container (:8080) -> php-fpm
        |
        | Nếu KHONG khai báo `trustProxies`, Laravel coi request là http://
        | dù client đang truy cập qua https://. Hậu quả:
        |   - `asset()` sinh link http:// -> trình duyet chặn mixed content,
        |     CSS/JS KHONG load -> giao dien mat style hoàn toàn.
        |   - form `action` sinh http:// -> browser tu chuyen sang https://
        |     bang 301 -> mat body POST -> dang nhap that bai.
        |
        | `at: '*'` tin moi proxy (chi app container, khong public truc tiep),
        | header mac dinh da bao gom X-Forwarded-Proto / X-Forwarded-Host.
        |
        */
        $middleware->trustProxies(at: '*');

        $middleware->api(prepend: [
            EnsureApiTenantContext::class,
            ForceJsonResponse::class,
        ]);

        $middleware->alias([
            'tenant' => EnsureTenantContext::class,
            'tenant.api' => EnsureApiTenantContext::class,
            'tenant.active' => EnsureOrganizationActive::class,
            'platform' => EnsurePlatformAdmin::class,
            'activity' => LogActivity::class,
            'permission' => CheckPermission::class,
            'permission.any' => CheckAnyPermission::class,
            'quota' => CheckSubscriptionQuota::class,
            'mfa' => EnsureMfaVerified::class,
            'password.changed' => EnsurePasswordChanged::class,
        ]);

        /*
        |--------------------------------------------------------------------------
        | Bắt buộc đổi mật khẩu (GĐ9 — bổ sung)
        |--------------------------------------------------------------------------
        |
        | Nếu quản trị viên đã đặt lại mật khẩu cho một tài khoản (cờ
        | `must_change_password`), người dùng phải đổi mật khẩu trước khi
        | dùng được bất kỳ chức năng nào.
        |
        | Middleware được gắn vào nhóm `web` (chạy SAU `StartSession` nên
        | `$request->user()` resolve được) và Tự bản thân nó kiểm tra user
        | đã đăng nhập hay chưa — khách chưa đăng nhập đi qua bình thường.
        |
        | KHÔNG dùng `appendToGroup('auth', ...)`: hàm đó TẠO MỘT group
        | `auth` mới chỉ chứa middleware được thêm, khiến `Authenticate` bị
        | mất khỏi group và route yêu cầu đăng nhập trả 404 thay vì 401.
        |
        */
        $middleware->web(append: [
            EnsurePasswordChanged::class,
            // Chống gian lận: một tài khoản chỉ được đăng nhập trên một
            // thiết bị (nếu tổ chức bật chính sách này).
            EnsureSingleDevice::class,
        ]);

        /*
        |--------------------------------------------------------------------------
        | Thứ tự middleware
        |--------------------------------------------------------------------------
        |
        | `EnsureTenantContext` (web) phải chạy SAU `auth` (cần biết người dùng
        | hiện tại) nhưng TRƯỚC `SubstituteBindings` — để route model binding
        | (ví dụ `reports/exports/{exportJob}`) được áp dụng global scope tenant
        | đúng tổ chức hiện tại. Nếu không, binding sẽ dùng `TenantContext`
        | còn sót từ request trước và trả 404 sai.
        |
        | `EnsureApiTenantContext` (API) chạy TRƯỚC `auth` để request không hợp
        | lệ trả 404 thay vì 401 (không rò rỉ trạng thái tài khoản/tổ chức).
        |
        */
        $middleware->priority([
            HandlePrecognitiveRequests::class,
            EncryptCookies::class,
            AddQueuedCookiesToResponse::class,
            StartSession::class,
            ShareErrorsFromSession::class,
            // API: tenant được xác định TRƯỚC khi xác thực token.
            EnsureApiTenantContext::class,
            AuthenticatesRequests::class,
            // Web: tenant được xác định SAU khi xác thực người dùng.
            EnsureTenantContext::class,
            ThrottleRequests::class,
            ThrottleRequestsWithRedis::class,
            AuthenticatesSessions::class,
            SubstituteBindings::class,
            Authorize::class,
        ]);

        $middleware->validateCsrfTokens(except: [
            'api/*',
            // Webhook thanh toán — cổng (MoMo/ZaloPay) gọi trực tiếp từ
            // server bên ngoài, không có CSRF token. Việc bảo mật dựa trên
            // xác thực chữ ký HMAC trong `PaymentService::handleNotification()`.
            'payment/webhook/*',
        ]);
    })
    ->withExceptions(function (Exceptions $exceptions): void {
        $exceptions->render(function (TenantMismatchException $e, $request) {
            return response()->json([
                'success' => false,
                'message' => $e->getMessage(),
                'code' => 'TENANT_MISMATCH',
            ], $e->getStatusCode());
        });

        $exceptions->render(function (QuotaExceededException $e, $request) {
            return response()->json([
                'success' => false,
                'message' => $e->getMessage(),
                'code' => 'QUOTA_EXCEEDED',
                'meta' => $e->meta,
            ], 409);
        });

        $exceptions->render(function (SubscriptionExpiredException $e, $request) {
            return response()->json([
                'success' => false,
                'message' => $e->getMessage(),
                'code' => 'SUBSCRIPTION_INACTIVE',
            ], 403);
        });

        /*
        |----------------------------------------------------------------------
        | GĐ8 — hạng mục 8.8: ẩn stack trace ở môi trường production
        |----------------------------------------------------------------------
        |
        | Ngoài `APP_DEBUG=false`, hệ thống dùng `render` closure riêng để bảo
        | đảm response lỗi KHÔNG bao giờ chứa stack trace, đường dẫn file hay
        | thông tin nội bộ — kể cả khi `APP_DEBUG` bị bật nhầm.
        |
        */

        $exceptions->render(function (Throwable $e, $request) {
            if (config('app.debug') || app()->environment('local', 'testing')) {
                return null;
            }

            /*
            |----------------------------------------------------------------------
            | Ngoại lệ framework: tra ve handler mac dinh cua Laravel
            |----------------------------------------------------------------------
            |
            | `AuthenticationException`, `AuthorizationException`,
            | `ValidationException`, `HttpResponseException` va moi
            | `HttpExceptionInterface` (404, 403, 429...) co handler rieng trong
            | Laravel. Neu closure generic nay "nuot" mat chung:
            |   - khach chua dang nhap bi 500 thay vi duoc redirect ve /login
            |   - URL sai bi 500 thay vi tra 404
            |
            | VI vay: neu exception thuoc nhom co handler framework thi
            | `return null` de Laravel tu xu ly dung. Cac exception la
            | "hong doi" (logic app sai) van duoc log + tra trang errors.500.
            |
            */
            $frameworkHandled = [
                \Illuminate\Auth\AuthenticationException::class,
                \Illuminate\Auth\Access\AuthorizationException::class,
                \Illuminate\Validation\ValidationException::class,
                \Illuminate\Http\Exceptions\HttpResponseException::class,
                \Illuminate\Session\TokenMismatchException::class,
                \Symfony\Component\HttpKernel\Exception\HttpExceptionInterface::class,
            ];

            foreach ($frameworkHandled as $handledClass) {
                if ($e instanceof $handledClass) {
                    return null;
                }
            }

            Log::error('Lỗi không xử lý được.', [
                'exception' => $e::class,
                'message' => $e->getMessage(),
                'file' => $e->getFile(),
                'line' => $e->getLine(),
                'path' => $request->path(),
                'ip' => $request->ip(),
            ]);

            $reference = Str::uuid()->toString();

            if ($request->expectsJson() || $request->is('api/*')) {
                return response()->json([
                    'success' => false,
                    'message' => 'Đã xảy ra lỗi không mong muốn. Vui lòng thử lại sau.',
                    'code' => 'INTERNAL_ERROR',
                    'reference' => $reference,
                ], 500);
            }

            return response()->view('errors.500', [
                'reference' => $reference,
            ], 500);
        });
    })->create();

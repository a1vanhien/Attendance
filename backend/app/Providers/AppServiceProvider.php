<?php

namespace App\Providers;

use App\Models\OrganizationProfile;
use App\Services\Ai\AiServiceClient;
use App\Services\Biometric\EmbeddingCipher;
use App\Services\Tenant\TenantContext;
use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Http\Request;
use Illuminate\Pagination\Paginator;
use Illuminate\Support\Facades\Blade;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Facades\View;
use Illuminate\Support\ServiceProvider;

class AppServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        // TenantContext là singleton theo request/job: mọi model dùng chung
        // một nguồn ngữ cảnh tổ chức hiện tại.
        $this->app->singleton(TenantContext::class);

        // Client tới AI microservice.
        $this->app->singleton(AiServiceClient::class, function () {
            $config = config('ai_service');

            return new AiServiceClient(
                baseUrl: $config['base_url'],
                serviceToken: (string) ($config['service_token'] ?? ''),
                timeout: $config['timeout_seconds'],
                connectTimeout: $config['connect_timeout_seconds'],
                retries: $config['retry_attempts'],
                heavyTimeout: $config['heavy_timeout_seconds'] ?? 60,
            );
        });

        // Khoá mã hóa embedding khuôn mặt (AES-256-GCM).
        $this->app->singleton(EmbeddingCipher::class, function () {
            return new EmbeddingCipher(EmbeddingCipher::keyFromConfig());
        });
    }

    public function boot(): void
    {
        // Dùng phân trang Bootstrap 5 (không phải Tailwind mặc định).
        Paginator::useBootstrapFive();

        $this->configureRateLimiting();
        $this->shareBranding();
        $this->shareVertical();
    }

    /**
     * Chia sẻ hồ sơ vertical của tổ chức hiện tại cho toàn bộ view.
     *
     * View dùng `$vertical->studentLabel`, `$vertical->teacherLabel`… để hiển
     * thị đúng nhãn theo loại tổ chức (Trường phổ thông / Trường Đại học /
     * Tổ chức chung) mà không phải hardcode.
    */
    protected function shareVertical(): void
    {
        View::composer('*', function ($view): void {
            $organization = request()->attributes->get('organization')
                ?? app(TenantContext::class)->organization();

            $view->with('vertical', $organization?->vertical());
        });

        // Helper Blade `@vertical` / `@vertical('studentLabel')` — lấy nhanh hồ sơ
        // vertical của tổ chức hiện tại mà không phải truyền `$vertical` tay.
        Blade::directive('vertical', function (string $expression = ''): string {
            $expression = trim($expression, "'\" ");

            if ($expression === '') {
                return "<?php echo optional(\$vertical ?? null)->studentLabel ?? ''; ?>";
            }

            return "<?php echo optional(\$vertical ?? null)->{$expression} ?? ''; ?>";
        });
    }

    /**
     * Chia sẻ biến thương hiệu của tổ chức cho toàn bộ view (GĐ8 — 8.6).
     *
     * Layout dùng `$brandingCss` để override màu chủ đạo & `$brandLogoUrl`
     * để hiển thị logo tổ chức.
    */
    protected function shareBranding(): void
    {
        View::composer('layouts.app', function ($view): void {
            $organization = request()->attributes->get('organization')
                ?? app(TenantContext::class)->organization();

            $profile = null;
            $css = [];

            if ($organization !== null) {
                $profile = OrganizationProfile::query()
                    ->where('organization_id', $organization->getKey())
                    ->first();

                // Biến thương hiệu TÁCH RIÊNG khỏi token theme.
                //
                // `--sap-primary` / `--sap-secondary` giờ thuộc về design
                // system (đổi theo light/dark). Màu tổ chức nằm ở
                // `--sap-brand-primary` / `--sap-brand-secondary` → dùng cho
                // logo, gradient brand, nhấn mạnh. Nếu ghi đè thẳng
                // `--sap-primary` thì chế độ tối sẽ mất màu xanh sáng.
                $css = [
                    '--sap-brand-primary' => $profile?->primary_color ?? '#1e3a8a',
                    '--sap-brand-secondary' => $profile?->secondary_color ?? '#2563eb',
                ];
            }

            $view->with([
                'brandProfile' => $profile,
                'brandLogoUrl' => $profile?->logo_path
                    ? route('organization.branding.logo')
                    : null,
                'brandingCss' => $css,
            ]);
        });
    }

    /**
     * Định nghĩa rate limiter (GĐ8 — hạng mục 8.8).
     *
     * - `login`     : chống brute-force đăng nhập.
     * - `api`       : mặc định cho toàn bộ endpoint `/api/v1/*`.
     * - `reports`   : truy vấn báo cáo nặng.
     * - `export`    : tạo file Excel nền.
    */
    protected function configureRateLimiting(): void
    {
        RateLimiter::for('login', function (Request $request): Limit {
            return Limit::perMinutes(1, (int) config('security.rate_limits.login', 10))
                ->by(strtolower((string) $request->input('email')).'|'.$request->ip());
        });

        RateLimiter::for('api', function (Request $request): Limit {
            return Limit::perMinutes(1, (int) config('security.rate_limits.api', 120))
                ->by($request->user()?->getKey() ?: $request->ip());
        });

        RateLimiter::for('reports', function (Request $request): Limit {
            return Limit::perMinutes(1, (int) config('security.rate_limits.reports', 60))
                ->by($request->user()?->getKey() ?: $request->ip());
        });

        RateLimiter::for('export', function (Request $request): Limit {
            return Limit::perMinutes(1, (int) config('security.rate_limits.export', 10))
                ->by($request->user()?->getKey() ?: $request->ip());
        });
    }
}

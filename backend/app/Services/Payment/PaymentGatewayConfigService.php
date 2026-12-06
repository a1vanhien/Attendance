<?php

namespace App\Services\Payment;

use App\Models\Payment;
use App\Models\PaymentGatewayConfig;
use Illuminate\Support\Facades\Log;

/**
 * Quản lý cấu hình cổng thanh toán (Super Admin cài đặt trên web).
 *
 * Nguồn cấu hình theo thứ tự ưu tiên:
 * 1. DB — bảng `payment_gateway_configs` (do Super Admin cài đặt trên UI).
 * 2. `.env` — fallback khi DB chưa có cấu hình cho cổng đó.
 *
 * Nhờ vậy hệ thống chạy được ngay khi mới cài (chưa có credential) và có thể
 * bật cổng thật chỉ bằng vài cú click trên giao diện — không cần sửa `.env`.
 */
class PaymentGatewayConfigService
{
    /**
     * Cache cấu hình trong RAM (theo key gateway) để không query DB mỗi request.
     *
     * @var array<string, array<string, mixed>>|null
     */
    protected ?array $cache = null;

    /**
     * Thông tin đầy đủ của một cổng (DB trộn `.env`).
     *
     * @return array<string, mixed>
     */
    public function config(string $gateway): array
    {
        $gateway = $this->normalizeGateway($gateway);

        if ($gateway === Payment::GATEWAY_MANUAL) {
            return [];
        }

        $fromEnv = (array) config('payment.'.$gateway, []);

        $fromDb = $this->fromDatabase($gateway);

        if ($fromDb === []) {
            return $fromEnv;
        }

        // DB đè lên `.env` cho các khoá có giá trị.
        return array_merge($fromEnv, array_filter(
            $fromDb,
            fn ($value): bool => $value !== null && $value !== ''
        ));
    }

    /**
     * Cấu hình đọc từ DB (đã giải mã).
     *
     * @return array<string, mixed>
     */
    protected function fromDatabase(string $gateway): array
    {
        $this->loadCache();

        return $this->cache[$gateway] ?? [];
    }

    /**
     * Nạp toàn bộ cấu hình từ DB vào cache.
     */
    protected function loadCache(): void
    {
        if ($this->cache !== null) {
            return;
        }

        $this->cache = [];

        try {
            PaymentGatewayConfig::query()
                ->get()
                ->each(function (PaymentGatewayConfig $config): void {
                    $this->cache[$config->gateway] = $config->credentials();
                });
        } catch (\Throwable $e) {
            // Bảng chưa migrate (chẳng hạn lúc chạy test) → dùng `.env`.
            Log::warning('Không đọc được cấu hình cổng thanh toán từ DB.', [
                'error' => $e->getMessage(),
            ]);

            $this->cache = [];
        }
    }

    /**
     * Xoá cache (gọi sau khi lưu cấu hình).
     */
    public function flushCache(): void
    {
        $this->cache = null;
    }

    /**
     * Cổng nào đang bật & đủ thông tin để dùng?
     *
     * @return array<int, string>
     */
    public function activeGateways(): array
    {
        $gateways = [Payment::GATEWAY_MANUAL];

        foreach ([Payment::GATEWAY_MOMO, Payment::GATEWAY_ZALOPAY] as $gateway) {
            if ($this->isUsable($gateway)) {
                $gateways[] = $gateway;
            }
        }

        return $gateways;
    }

    /**
     * Cổng đã bật trong DB và có đủ thông tin chưa?
     */
    public function isUsable(string $gateway): bool
    {
        $gateway = $this->normalizeGateway($gateway);

        if ($gateway === Payment::GATEWAY_MANUAL) {
            return true;
        }

        // Cổng bị tắt trong DB → không dùng, kể cả khi `.env` có đủ thông tin.
        $record = $this->record($gateway);

        if ($record !== null) {
            return $record->is_active && $record->isConfigured();
        }

        // Không có bản ghi trong DB → fallback `.env`.
        return $this->hasEnvCredentials($gateway);
    }

    /**
     * Cổng mặc định.
     *
     * Thứ tự ưu tiên:
     * 1. Cổng Super Admin đánh dấu mặc định trên web (đang bật & đủ thông tin).
     * 2. `PAYMENT_GATEWAY` trong `.env` (nếu dùng được).
     * 3. Cổng online duy nhất đang khả dụng (trải nghiệm tốt khi mới bật 1 cổng).
     * 4. `manual` — chuyển khoản thủ công.
     */
    public function defaultGateway(): string
    {
        $record = $this->defaultRecord();

        if ($record !== null && $record->is_active && $record->isConfigured()) {
            return $record->gateway;
        }

        $configured = (string) config('payment.gateway', Payment::GATEWAY_MANUAL);

        // `.env` chỉ định một cổng online cụ thể → tôn trọng lựa chọn đó.
        if ($configured !== Payment::GATEWAY_MANUAL && $this->isUsable($configured)) {
            return $configured;
        }

        // Chỉ có đúng một cổng online khả dụng → dùng làm mặc định.
        $online = array_values(array_filter(
            $this->activeGateways(),
            fn (string $gateway): bool => $gateway !== Payment::GATEWAY_MANUAL,
        ));

        if (count($online) === 1) {
            return $online[0];
        }

        return Payment::GATEWAY_MANUAL;
    }

    /**
     * Bản ghi cấu hình của một cổng trong DB (null nếu chưa có).
     */
    public function record(string $gateway): ?PaymentGatewayConfig
    {
        $gateway = $this->normalizeGateway($gateway);

        if ($gateway === Payment::GATEWAY_MANUAL) {
            return null;
        }

        try {
            return PaymentGatewayConfig::query()->where('gateway', $gateway)->first();
        } catch (\Throwable) {
            return null;
        }
    }

    /**
     * Bản ghi được đánh dấu mặc định trong DB.
     */
    public function defaultRecord(): ?PaymentGatewayConfig
    {
        try {
            return PaymentGatewayConfig::query()
                ->where('is_default', true)
                ->orderByDesc('updated_at')
                ->first();
        } catch (\Throwable) {
            return null;
        }
    }

    /**
     * Toàn bộ cấu hình (cho trang quản lý của Super Admin).
     *
     * @return array<int, array<string, mixed>>
     */
    public function overview(): array
    {
        $rows = [];

        foreach ([Payment::GATEWAY_MOMO, Payment::GATEWAY_ZALOPAY] as $gateway) {
            $record = $this->record($gateway);
            $credentials = $this->config($gateway);

            $rows[] = [
                'gateway' => $gateway,
                'label' => Payment::gatewayLabel($gateway),
                'name' => $record?->displayName() ?? Payment::gatewayLabel($gateway),
                'exists' => $record !== null,
                'is_active' => (bool) ($record?->is_active ?? false),
                'is_default' => (bool) ($record?->is_default ?? false),
                'notes' => $record?->notes,
                'updated_at' => $record?->updated_at,
                'configured' => $this->hasRequiredCredentials($gateway, $credentials),
                'usable' => $this->isUsable($gateway),
                'credentials' => $credentials,
                'env_fallback' => $record === null,
            ];
        }

        return $rows;
    }

    /**
     * Lưu cấu hình của một cổng.
     *
     * @param  array<string, mixed>  $credentials
     */
    public function save(
        string $gateway,
        array $credentials,
        bool $isActive,
        bool $isDefault,
        ?string $name = null,
        ?string $notes = null,
        ?int $updatedBy = null,
    ): PaymentGatewayConfig {
        $gateway = $this->normalizeGateway($gateway);

        if ($gateway === Payment::GATEWAY_MANUAL) {
            throw new \InvalidArgumentException('Cổng "thủ công" không cần cấu hình.');
        }

        $record = $this->record($gateway) ?? new PaymentGatewayConfig(['gateway' => $gateway]);

        // Secret đã lưu mà form không gửi lại → giữ nguyên giá trị cũ.
        $merged = $credentials;

        foreach ($this->secretKeys($gateway) as $secretKey) {
            if (! array_key_exists($secretKey, $merged) || $merged[$secretKey] === '') {
                $existing = $record->credentials()[$secretKey] ?? null;

                if ($existing !== null && $existing !== '') {
                    $merged[$secretKey] = $existing;
                }
            }
        }

        $record->gateway = $gateway;
        $record->name = $name ?: Payment::gatewayLabel($gateway);
        $record->is_active = $isActive;
        $record->is_default = $isDefault;
        $record->notes = $notes;
        $record->updated_by_user_id = $updatedBy;
        $record->setCredentials($merged);
        $record->save();

        if ($isDefault) {
            $this->clearOtherDefaults($gateway);
        }

        $this->flushCache();

        return $record->fresh();
    }

    /**
     * Bỏ cờ mặc định của các cổng khác.
     */
    protected function clearOtherDefaults(string $except): void
    {
        try {
            PaymentGatewayConfig::query()
                ->where('gateway', '!=', $except)
                ->update(['is_default' => false]);
        } catch (\Throwable $e) {
            Log::warning('Không bỏ được cờ mặc định của các cổng khác.', [
                'error' => $e->getMessage(),
            ]);
        }
    }

    /**
     * Xoá cấu hình của một cổng (quay về dùng `.env`).
     */
    public function delete(string $gateway): void
    {
        $gateway = $this->normalizeGateway($gateway);

        $record = $this->record($gateway);

        if ($record === null) {
            return;
        }

        $record->delete();

        $this->flushCache();
    }

    /**
     * Các khoá bí mật — không gửi lại từ form thì giữ giá trị cũ.
     *
     * @return array<int, string>
     */
    protected function secretKeys(string $gateway): array
    {
        return match ($gateway) {
            Payment::GATEWAY_MOMO => ['access_token', 'secret_key'],
            Payment::GATEWAY_ZALOPAY => ['app_secret'],
            default => [],
        };
    }

    /**
     * Cổng đã có đủ thông tin bắt buộc chưa?
     *
     * @param  array<string, mixed>  $credentials
     */
    public function hasRequiredCredentials(string $gateway, array $credentials): bool
    {
        return match ($gateway) {
            Payment::GATEWAY_MOMO => ($credentials['partner_code'] ?? '') !== ''
                && ($credentials['access_token'] ?? '') !== ''
                && ($credentials['secret_key'] ?? '') !== '',
            Payment::GATEWAY_ZALOPAY => ($credentials['app_id'] ?? '') !== ''
                && ($credentials['app_secret'] ?? '') !== '',
            default => false,
        };
    }

    /**
     * `.env` có đủ thông tin cho cổng này không?
     */
    protected function hasEnvCredentials(string $gateway): bool
    {
        return $this->hasRequiredCredentials($gateway, (array) config('payment.'.$gateway, []));
    }

    /**
     * Chuẩn hoá tên cổng.
     */
    protected function normalizeGateway(string $gateway): string
    {
        $gateway = strtolower(trim($gateway));

        return in_array($gateway, [Payment::GATEWAY_MOMO, Payment::GATEWAY_ZALOPAY], true)
            ? $gateway
            : Payment::GATEWAY_MANUAL;
    }
}

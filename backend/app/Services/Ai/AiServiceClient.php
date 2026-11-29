<?php

namespace App\Services\Ai;

use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\PendingRequest;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use RuntimeException;

/**
 * Client HTTP tới AI microservice.
 *
 * AI service KHÔNG truy cập cơ sở dữ liệu — mọi trao đổi đều qua REST nội
 * bộ kèm header X-Service-Token (đối xứng).
 *
 * Chính sách:
 *  - Timeout ngắn (mặc định 5s) + connect timeout riêng (2s).
 *  - Retry tự động cho lỗi mạng/5xx, backoff tuyến tính, không retry lỗi 4xx
 *    vì đó là lỗi nghiệp vụ (ảnh kém, không có mặt...).
 *  - Lỗi nghiệp vụ được ném ra dưới dạng `AiServiceException` để tầng trên
 *    hiển thị thông báo tiếng Việt; lỗi hệ thống được ném `RuntimeException`.
 */
class AiServiceClient
{
    /**
     * @param  int  $retries  Số lần thử lại cho lỗi mạng / 5xx.
     */
    public function __construct(
        protected string $baseUrl,
        protected string $serviceToken,
        protected int $timeout,
        protected int $connectTimeout = 2,
        protected int $retries = 1,
    ) {}

    protected function client(): PendingRequest
    {
        return Http::baseUrl(rtrim($this->baseUrl, '/'))
            ->withHeaders(['X-Service-Token' => $this->serviceToken])
            ->acceptJson()
            ->connectTimeout($this->connectTimeout)
            ->timeout($this->timeout);
    }

    /**
     * Đăng ký khuôn mặt: trả về embedding để Laravel mã hóa & lưu trữ.
     *
     * @param  array<string, mixed>  $payload
     * @return array<string, mixed>
     */
    public function enroll(array $payload): array
    {
        return $this->post('/api/v1/enroll', $payload);
    }

    /**
     * Nhận diện khuôn mặt trong ảnh.
     *
     * @param  array<string, mixed>  $payload
     * @return array<string, mixed>
     */
    public function recognize(array $payload): array
    {
        return $this->post('/api/v1/recognize', $payload);
    }

    /**
     * Xác minh 1-1 với một embedding cụ thể.
     *
     * @param  array<string, mixed>  $payload
     * @return array<string, mixed>
     */
    public function verify(array $payload): array
    {
        return $this->post('/api/v1/verify', $payload);
    }

    /**
     * Kiểm tra liveness độc lập.
     *
     * @param  array<string, mixed>  $payload
     * @return array<string, mixed>
     */
    public function liveness(array $payload): array
    {
        return $this->post('/api/v1/liveness', $payload);
    }

    /**
     * Xoá cache chống replay của một thành viên.
     *
     * Dùng khi người dùng chủ động bắt đầu lại (xoá template rồi đăng ký
     * mới) — cache cũ không còn ý nghĩa và sẽ chặn nhầm phiên mới.
     */
    public function resetReplayCache(int $organizationId, ?int $memberId = null): void
    {
        try {
            $this->client()->post('/api/v1/liveness/reset', [
                'organization_id' => $organizationId,
                'member_id' => $memberId,
            ]);
        } catch (\Throwable $e) {
            Log::warning('Không xoá được cache chống replay.', [
                'error' => $e->getMessage(),
            ]);
        }
    }

    /**
     * Healthcheck AI service.
     *
     * @return array<string, mixed>
     */
    public function health(): array
    {
        $response = $this->client()->get('/health');

        if (! $response->successful()) {
            throw new RuntimeException('AI service không khỏe: '.$response->status());
        }

        return $response->json() ?? [];
    }

    /**
     * Trạng thái model đang nạp (dùng cho trang quản trị).
     *
     * @return array<string, mixed>
     */
    public function status(): array
    {
        try {
            return $this->health();
        } catch (\Throwable $e) {
            return [
                'status' => 'unavailable',
                'message' => $e->getMessage(),
            ];
        }
    }

    /**
     * @param  array<string, mixed>  $payload
     * @return array<string, mixed>
     */
    protected function post(string $uri, array $payload): array
    {
        $attempt = 0;
        $maxAttempts = max(1, $this->retries + 1);

        beginning:
        $attempt++;

        try {
            $response = $this->client()->post($uri, $payload);
        } catch (ConnectionException $e) {
            if ($attempt < $maxAttempts) {
                Log::warning('AI service không phản hồi — thử lại.', [
                    'uri' => $uri,
                    'attempt' => $attempt,
                    'error' => $e->getMessage(),
                ]);

                // Backoff tuyến tính: 300ms, 600ms, ...
                usleep($attempt * 300_000);

                goto beginning;
            }

            Log::error('AI service không phản hồi.', [
                'uri' => $uri,
                'attempts' => $attempt,
                'error' => $e->getMessage(),
            ]);

            throw new AiServiceUnavailableException(
                'Không thể kết nối tới AI service: '.$e->getMessage(),
                previous: $e,
            );
        }

        $body = $response->json() ?? [];

        // Lỗi 5xx là lỗi tạm thời của AI service — thử lại.
        if ($response->serverError() && $attempt < $maxAttempts) {
            Log::warning('AI service trả lỗi 5xx — thử lại.', [
                'uri' => $uri,
                'attempt' => $attempt,
                'status' => $response->status(),
            ]);

            usleep($attempt * 300_000);

            goto beginning;
        }

        if (! $response->successful()) {
            Log::warning('AI service trả lỗi.', [
                'uri' => $uri,
                'status' => $response->status(),
                'code' => $body['code'] ?? null,
            ]);

            // 5xx (model chưa nạp xong, service lỗi nội bộ) là lỗi HỆ THỐNG,
            // không phải lỗi nghiệp vụ -> dùng `AiServiceUnavailableException`
            // để tầng trên hiển thị hướng dẫn cho người dùng. Vẫn giữ mã lỗi
            // gốc của AI service (vd `MODEL_NOT_READY`) để dễ chẩn đoán.
            if ($response->serverError()) {
                throw new AiServiceUnavailableException(
                    (string) ($body['message'] ?? 'AI service đang gặp sự cố (HTTP '.$response->status().').'),
                    (string) ($body['code'] ?? 'AI_UNAVAILABLE'),
                    $response->status(),
                );
            }

            throw new AiServiceException(
                $body['message'] ?? 'AI service trả lỗi.',
                $body['code'] ?? 'AI_SERVICE_ERROR',
                $response->status(),
            );
        }

        return $body['data'] ?? [];
    }
}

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
 * - Timeout ngắn (mặc định 5s) + connect timeout riêng (2s).
 * - Retry tự động cho lỗi mạng/5xx, backoff tuyến tính, không retry lỗi 4xx
 * vì đó là lỗi nghiệp vụ (ảnh kém, không có mặt...).
 * - Lỗi nghiệp vụ được ném ra dưới dạng `AiServiceException` để tầng trên
 * hiển thị thông báo tiếng Việt; lỗi hệ thống được ném `RuntimeException`.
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
        protected int $heavyTimeout = 60,
    ) {}

    /**
     * Endpoint KHÔNG được retry.
     *
     * LÝ DO: các endpoint này **tiêu thụ nonce** (nonce dùng một lần).
     * Khi request đã tới server nhưng client timeout, server vẫn xử lý xong
     * và đánh dấu nonce đã dùng. Nếu client retry, lần hai bị từ chối với
     * `INVALID_LIVENESS_SESSION` — người dùng thấy thông báo
     * "Phiên kiểm tra sống không hợp lệ hoặc đã hết hạn" dù lần đầu đã
     * thành công.
     *
     * Thay vào đó, lỗi timeout được ném ra để tầng trên báo cho người dùng
     * thử lại (frontend sẽ lấy nonce MỚI).
     *
     * @var array<int, string>
     */
    protected const NON_RETRYABLE = [
        '/api/v1/enroll/gesture',
        '/api/v1/enroll',
        '/api/v1/liveness',
        '/api/v1/authenticate',
    ];

    /**
     * Endpoint này có tiêu thụ nonce không?
     */
    protected function consumesNonce(string $uri): bool
    {
        foreach (self::NON_RETRYABLE as $path) {
            if (str_starts_with($uri, $path)) {
                return true;
            }
        }

        return false;
    }

    /**
     * Timeout cho endpoint.
     *
     * Endpoint nặng (đăng ký khuôn mặt theo hướng quay, liveness) xử lý
     * hàng chục frame nên cần timeout lớn hơn nhiều so với `/detect`
     * (chỉ 1 ảnh, ~0.2s). Timeout quá ngắn khiến client ngắt kết nối trong
     * khi server còn đang xử lý → nonce bị tiêu thụ mà kết quả bị mất.
     */
    protected function timeoutFor(string $uri): int
    {
        return $this->consumesNonce($uri) ? $this->heavyTimeout : $this->timeout;
    }

    protected function client(?int $timeout = null): PendingRequest
    {
        return Http::baseUrl(rtrim($this->baseUrl, '/'))
            ->withHeaders(['X-Service-Token' => $this->serviceToken])
            ->acceptJson()
            ->connectTimeout($this->connectTimeout)
            ->timeout($timeout ?? $this->timeout);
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
     * Đăng ký khuôn mặt bằng thử thách QUAY HƯỚNG (gesture) — 1 round-trip.
     *
     * Client chỉ cần làm theo chuỗi hướng server cấp (ngẩng lên / cúi xuống /
     * quay trái / quay phải) và chụp ảnh riêng cho từng hướng. Ảnh dùng để
     * đăng ký chính là các ảnh đó — không cần chụp ảnh riêng, không cần đếm
     * chớm mắt.
     *
     * Server tự đo lại: góc quay (từ 5 mốc SCRFD), chất lượng từng ảnh, tính
     * nhất quán giữa các ảnh → trả về embedding đã gộp đa góc.
     *
     * @param  array<string, mixed>  $payload
     * @return array<string, mixed>
    */
    public function enrollGesture(array $payload): array
    {
        return $this->post('/api/v1/enroll/gesture', $payload);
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
     * Xác thực đầy đủ 1-1: liveness → chất lượng → so khớp, trong 1 round-trip.
     *
     * Đây là endpoint CHÍNH cho luồng điểm danh. Thay vì gọi `/verify` rồi
     * `/liveness` (2 lần, và similarity bị tính trên ảnh có thể là ảnh in),
     * toàn bộ chuỗi kiểm tra được gộp lại — liveness chạy TRƯỚC nên ảnh giả
     * bị loại trước khi trích xuất embedding.
     *
     * @param  array<string, mixed>  $payload
     * @return array<string, mixed>
    */
    public function authenticate(array $payload): array
    {
        return $this->post('/api/v1/authenticate', $payload);
    }

    /**
     * Phát hiện khuôn mặt — chỉ trả về bbox, KHÔNG trích xuất embedding.
     *
     * Dùng để frontend định vị khuôn mặt trong thời gian thực (hướng dẫn
     * "đưa mặt vào giữa khung"). Bộ dò da phía trình duyệt không đủ chính
     * xác khi nền có tông màu da.
     *
     * @param  array<string, mixed>  $payload
     * @return array<string, mixed>
    */
    public function detect(array $payload): array
    {
        return $this->post('/api/v1/detect', $payload);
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
     * Cấp nonce cho một phiên liveness mới.
     *
     * Nonce dùng MỘT lần — sau khi xác minh xong thì không dùng lại được.
     * Nhờ vậy kẻ tấn công không thể ghi lại một chuỗi frame hợp lệ rồi phát
     * lại nhiều lần (mỗi lần đều cần một nonce mới từ server).
     *
     * @param  array<string, mixed>  $payload
     * @return array<string, mixed>
    */
    public function livenessSession(array $payload): array
    {
        return $this->post('/api/v1/liveness/session', $payload);
    }

    /**
     * Chuẩn hoá chuỗi frame liveness về định dạng AI service nhận.
     *
     * Frontend gửi frame theo format MỚI:
     * `{"image": "<base64>", "t": 1733000000123}` — kèm timestamp để server
     * kiểm tra nhịp frame (chống bơm ảnh từ đĩa).
     *
     * Format CŨ là chuỗi base64 thuần — vẫn được chấp nhận để tương thích.
     *
     * Hàm này giữ nguyên cả các format (AI service tự giải mã), chỉ lọc bỏ
     * các phần tử rác để payload luôn sạch.
     *
     * @param  array<int, mixed>  $frames
     * @return array<int, mixed>
    */
    public static function normalizeFrames(array $frames): array
    {
        $normalized = [];

        foreach ($frames as $frame) {
            if (is_string($frame)) {
                if ($frame !== '') {
                    $normalized[] = $frame;
                }

                continue;
            }

            if (! is_array($frame)) {
                continue;
            }

            $image = $frame['image'] ?? null;

            if (! is_string($image) || $image === '') {
                continue;
            }

            $timestamp = $frame['t'] ?? null;

            $entry = [
                'image' => $image,
                't' => is_numeric($timestamp) ? (int) $timestamp : null,
            ];

            $normalized[] = $entry;
        }

        return $normalized;
    }

    /**
     * Chuẩn hoá chuỗi ảnh QUAY HƯỚNG về định dạng AI service nhận.
     *
     * Mỗi ảnh mang theo nhãn hướng (`up`/`down`/`left`/`right`) để server biết
     * ảnh nào thuộc hướng nào — nhưng server vẫn TỰ đo lại góc quay từ 5 mốc
     * SCRFD, không tin client.
     *
     * @param  array<int, mixed>  $frames
     * @return array<int, mixed>
    */
    public static function normalizeDirectionFrames(array $frames): array
    {
        $normalized = [];

        foreach ($frames as $frame) {
            if (is_string($frame)) {
                // Chuỗi base64 thuần — không có nhãn hướng → bỏ qua (server
                // cần biết ảnh này thuộc hướng nào để đo).
                continue;
            }

            if (! is_array($frame)) {
                continue;
            }

            $image = $frame['image'] ?? null;

            if (! is_string($image) || $image === '') {
                continue;
            }

            $timestamp = $frame['t'] ?? null;
            $direction = $frame['direction'] ?? null;

            $entry = [
                'image' => $image,
                't' => is_numeric($timestamp) ? (int) $timestamp : null,
            ];

            if (is_string($direction) && $direction !== '') {
                $entry['direction'] = $direction;
            }

            $normalized[] = $entry;
        }

        return $normalized;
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

        // Endpoint tiêu thụ nonce: retry sẽ gây INVALID_LIVENESS_SESSION.
        $canRetry = ! $this->consumesNonce($uri);

        beginning:
        $attempt++;

        try {
            $response = $this->client($this->timeoutFor($uri))->post($uri, $payload);
        } catch (ConnectionException $e) {
            if ($canRetry && $attempt < $maxAttempts) {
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
                'retryable' => $canRetry,
            ]);

            // Endpoint tiêu thụ nonce: thông báo rõ ràng để người dùng bấm
            // "thử lại" (frontend lấy nonce MỚI) thay vì tự retry ở đây.
            $message = $canRetry
                ? 'Không thể kết nối tới AI service: '.$e->getMessage()
                : 'AI service xử lý quá lâu. Vui lòng thử lại để lấy phiên kiểm tra sống mới.';

            throw new AiServiceUnavailableException($message, previous: $e);
        }

        $body = $response->json() ?? [];

        // Lỗi 5xx là lỗi tạm thời của AI service — thử lại.
        if ($response->serverError() && $canRetry && $attempt < $maxAttempts) {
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

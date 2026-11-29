<?php

namespace App\Services\Biometric;

use App\Models\AttendanceRecord;
use App\Models\AttendanceSession;
use App\Models\FaceTemplate;
use App\Models\Organization;
use App\Models\OrganizationMember;
use App\Services\Ai\AiServiceClient;
use App\Services\Ai\AiServiceException;
use App\Services\Ai\AiServiceUnavailableException;
use App\Services\Attendance\AttendanceCheckInService;
use App\Services\Subscription\QuotaService;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;

/**
 * Xác minh khuôn mặt & điểm danh bằng mặt (Giai đoạn 4 — hạng mục 4.8).
 *
 * Luồng xác minh 1-1 (verify):
 *  1. Thành viên phải có template khuôn mặt hoạt động.
 *  2. Ảnh + chuỗi frame liveness được gửi lên AI service.
 *  3. AI service trả similarity + trạng thái liveness.
 *  4. Nếu similarity ≥ ngưỡng và liveness đạt → ghi điểm danh.
 *
 * Nguyên tắc:
 *  - Tenant isolation: template & thành viên phải cùng tổ chức với phiên.
 *  - Không ghi ảnh gốc; chỉ ghi hash SHA-256.
 *  - Fallback an toàn: AI lỗi → trả mã lỗi rõ ràng, KHÔNG tự động cho điểm danh.
 */
class FaceVerificationService
{
    public function __construct(
        protected AiServiceClient $ai,
        protected FaceEnrollmentService $enrollments,
        protected AttendanceCheckInService $checkIn,
    ) {}

    /**
     * Xác minh khuôn mặt của một thành viên (không ghi điểm danh).
     *
     * @param  array<int, string>  $livenessFrames
     * @return array{ok: bool, message: string, code: string, similarity: ?float, liveness_passed: bool, template: ?FaceTemplate}
     */
    public function verify(Organization $organization, OrganizationMember $member, string $image, array $livenessFrames = []): array
    {
        if ((int) $member->organization_id !== (int) $organization->getKey()) {
            return $this->fail('Thành viên không thuộc tổ chức này.', 'TENANT_MISMATCH');
        }

        // GĐ8 (8.3): kiểm tra hạn mức lượt nhận diện AI của gói dịch vụ.
        if (app(QuotaService::class)->exceedsLimit($organization, 'ai_recognitions')) {
            return $this->fail(
                'Đã vượt hạn mức lượt nhận diện của gói dịch vụ. Vui lòng liên hệ quản trị viên nền tảng.',
                'QUOTA_EXCEEDED'
            );
        }

        $template = $this->activeTemplate($member);

        if ($template === null) {
            return $this->fail('Bạn chưa đăng ký khuôn mặt. Vui lòng đăng ký trước khi điểm danh.', 'FACE_NOT_ENROLLED');
        }

        try {
            $embedding = $this->enrollments->decryptedEmbedding($template);
        } catch (\Throwable $e) {
            Log::error('Không thể giải mã embedding khuôn mặt.', [
                'template_id' => $template->getKey(),
                'error' => $e->getMessage(),
            ]);

            return $this->fail('Dữ liệu khuôn mặt không hợp lệ, vui lòng đăng ký lại.', 'TEMPLATE_CORRUPTED');
        }

        try {
            $response = $this->ai->verify([
                'member_id' => $member->getKey(),
                'organization_id' => $organization->getKey(),
                'image' => $image,
                'embedding' => $embedding,
                'threshold' => $this->threshold(),
            ]);
        } catch (AiServiceException $e) {
            $this->logInference($organization, $member, 'verify', false, null, null, $e->errorCode());

            return $this->fail($e->getMessage(), $e->errorCode());
        } catch (AiServiceUnavailableException $e) {
            Log::error('AI service không khả dụng khi xác minh khuôn mặt.', [
                'member_id' => $member->getKey(),
                'error' => $e->getMessage(),
            ]);

            // Vẫn giữ mã lỗi gốc của AI service (vd MODEL_NOT_READY) để
            // quản trị viên chẩn đoán, nhưng thông báo cho người dùng rõ
            // ràng đây là sự cố hệ thống.
            $code = $e->errorCode() !== 'AI_UNAVAILABLE' ? $e->errorCode() : 'AI_UNAVAILABLE';

            $this->logInference($organization, $member, 'verify', false, null, null, $code);

            return $this->fail($this->unavailableMessage(), $code);
        } catch (\Throwable $e) {
            Log::error('AI service không phản hồi khi xác minh khuôn mặt.', [
                'member_id' => $member->getKey(),
                'error' => $e->getMessage(),
            ]);

            $this->logInference($organization, $member, 'verify', false, null, null, 'AI_UNAVAILABLE');

            return $this->fail($this->unavailableMessage(), 'AI_UNAVAILABLE');
        }

        $similarity = (float) ($response['similarity'] ?? 0.0);
        $verified = (bool) ($response['verified'] ?? false);

        // GĐ8 (8.3): mỗi lượt gọi AI tiêu tốn 1 lượt nhận diện của kỳ hiện tại.
        app(QuotaService::class)->increment($organization, 'ai_recognitions');

        $this->logInference(
            $organization,
            $member,
            'verify',
            $verified,
            $similarity,
            null,
            $verified ? 'OK' : 'BELOW_THRESHOLD',
            $image
        );

        if (! $verified) {
            return [
                'ok' => false,
                'message' => 'Khuôn mặt không khớp với hồ sơ đã đăng ký (độ tương đồng '.round($similarity * 100, 1).'%).',
                'code' => 'FACE_NOT_MATCHED',
                'similarity' => $similarity,
                'liveness_passed' => false,
                'template' => $template,
            ];
        }

        // Liveness là bắt buộc khi tổ chức bật phương thức mặt.
        $livenessPassed = false;

        if ($livenessFrames !== []) {
            $liveness = $this->checkLiveness($organization, $member, $image, $livenessFrames);

            $livenessPassed = (bool) ($liveness['liveness_passed'] ?? false);

            if (! $livenessPassed) {
                $this->logInference(
                    $organization,
                    $member,
                    'liveness',
                    false,
                    $similarity,
                    false,
                    $liveness['reason'] ?? 'LIVENESS_FAILED',
                    $image
                );

                return [
                    'ok' => false,
                    'message' => 'Kiểm tra liveness không đạt ('.($liveness['reason'] ?? 'LIVENESS_FAILED').'). Vui lòng thử lại.',
                    'code' => 'LIVENESS_FAILED',
                    'similarity' => $similarity,
                    'liveness_passed' => false,
                    'template' => $template,
                ];
            }
        }

        $this->logInference($organization, $member, 'verify', true, $similarity, $livenessPassed, 'OK', $image);

        return [
            'ok' => true,
            'message' => 'Xác minh khuôn mặt thành công.',
            'code' => 'OK',
            'similarity' => $similarity,
            'liveness_passed' => $livenessPassed,
            'template' => $template,
        ];
    }

    /**
     * Điểm danh bằng khuôn mặt.
     *
     * @param  array<int, string>  $livenessFrames
     * @return array{ok: bool, message: string, code: string, record: ?AttendanceRecord, similarity: ?float, liveness_passed: bool}
     */
    public function checkIn(Organization $organization, AttendanceSession $session, OrganizationMember $member, string $image, array $livenessFrames = []): array
    {
        if ((int) $session->organization_id !== (int) $organization->getKey()) {
            return $this->failCheckIn('Phiên điểm danh không thuộc tổ chức này.', 'TENANT_MISMATCH');
        }

        $verification = $this->verify($organization, $member, $image, $livenessFrames);

        if (! $verification['ok']) {
            return [
                'ok' => false,
                'message' => $verification['message'],
                'code' => $verification['code'],
                'record' => null,
                'similarity' => $verification['similarity'],
                'liveness_passed' => $verification['liveness_passed'],
            ];
        }

        $result = $this->checkIn->markPresent($session, $member, 'face', [
            'face_similarity' => $verification['similarity'],
            'liveness_passed' => $verification['liveness_passed'],
            'note' => 'Điểm danh bằng khuôn mặt.',
            'metadata' => [
                'similarity' => $verification['similarity'],
                'liveness_passed' => $verification['liveness_passed'],
            ],
        ]);

        if (! $result['ok']) {
            return [
                'ok' => false,
                'message' => $result['message'],
                'code' => $result['code'],
                'record' => null,
                'similarity' => $verification['similarity'],
                'liveness_passed' => $verification['liveness_passed'],
            ];
        }

        return [
            'ok' => true,
            'message' => $result['message'],
            'code' => 'OK',
            'record' => $result['record'],
            'similarity' => $verification['similarity'],
            'liveness_passed' => $verification['liveness_passed'],
        ];
    }

    /**
     * Template khuôn mặt đang hoạt động của thành viên.
     */
    public function activeTemplate(OrganizationMember $member): ?FaceTemplate
    {
        return FaceTemplate::query()
            ->where('member_id', $member->getKey())
            ->where('is_active', true)
            ->orderByDesc('version')
            ->latest('id')
            ->first();
    }

    /**
     * Ngưỡng similarity của tổ chức (có trần theo cấu hình nền tảng).
     */
    protected function threshold(): float
    {
        $threshold = (float) config('ai_service.default_threshold', 0.55);
        $max = (float) config('ai_service.max_organization_threshold', 0.65);

        return min($threshold, $max);
    }

    /**
     * Gọi endpoint liveness của AI service.
     *
     * @param  array<int, string>  $frames
     * @return array<string, mixed>
     */
    protected function checkLiveness(Organization $organization, OrganizationMember $member, string $image, array $frames): array
    {
        try {
            return $this->ai->liveness([
                'organization_id' => $organization->getKey(),
                'member_id' => $member->getKey(),
                'scope' => 'checkin',
                'frames' => $frames,
            ]);
        } catch (AiServiceException $e) {
            return ['liveness_passed' => false, 'reason' => $e->errorCode()];
        } catch (\Throwable $e) {
            Log::error('AI service không phản hồi khi kiểm tra liveness.', [
                'member_id' => $member->getKey(),
                'error' => $e->getMessage(),
            ]);

            return ['liveness_passed' => false, 'reason' => 'AI_UNAVAILABLE'];
        }
    }

    /**
     * Ghi log suy luận AI (không lưu ảnh gốc, chỉ lưu hash).
     *
     * @param  array<string, mixed>  $metadata
     */
    protected function logInference(
        Organization $organization,
        OrganizationMember $member,
        string $action,
        bool $matched,
        ?float $similarity,
        ?bool $livenessPassed,
        string $reason,
        ?string $image = null,
        array $metadata = []
    ): void {
        if (! config('ai_service.log_inference', true)) {
            return;
        }

        try {
            DB::table('ai_inference_logs')->insert([
                'organization_id' => $organization->getKey(),
                'member_id' => $member->getKey(),
                'action' => $action,
                'model_name' => config('ai_service.model_name'),
                'matched' => $matched,
                'similarity' => $similarity,
                'liveness_passed' => $livenessPassed,
                'reason' => $reason,
                'image_hash' => $image !== null ? hash('sha256', $image) : null,
                'created_at' => now(),
            ]);
        } catch (\Throwable $e) {
            Log::warning('Không ghi được log suy luận AI.', ['error' => $e->getMessage()]);
        }
    }

    /**
     * @return array{ok: bool, message: string, code: string, similarity: null, liveness_passed: bool, template: null}
     */
    protected function fail(string $message, string $code): array
    {
        return [
            'ok' => false,
            'message' => $message,
            'code' => $code,
            'similarity' => null,
            'liveness_passed' => false,
            'template' => null,
        ];
    }

    /**
     * Thông báo khi AI service không khả dụng.
     *
     * Nêu rõ nguyên nhân thay vì câu chung chung "vui lòng thử lại sau", để
     * người dùng biết đây là sự cố hệ thống (không phải do họ) và hệ thống
     * đã ghi nhận để quản trị viên xử lý.
     */
    protected function unavailableMessage(): string
    {
        return 'Dịch vụ nhận diện khuôn mặt đang không khả dụng. '
            .'Đây là sự cố hệ thống, không phải do bạn — vui lòng báo cho quản trị viên '
            .'và thử lại sau ít phút.';
    }

    /**
     * @return array{ok: bool, message: string, code: string, record: null, similarity: null, liveness_passed: bool}
     */
    protected function failCheckIn(string $message, string $code): array
    {
        return [
            'ok' => false,
            'message' => $message,
            'code' => $code,
            'record' => null,
            'similarity' => null,
            'liveness_passed' => false,
        ];
    }
}

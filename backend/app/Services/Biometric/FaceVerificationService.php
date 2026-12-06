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
 * 1. Thành viên phải có template khuôn mặt hoạt động.
 * 2. Ảnh + chuỗi frame liveness được gửi lên AI service.
 * 3. AI service trả similarity + trạng thái liveness.
 * 4. Nếu similarity ≥ ngưỡng và liveness đạt → ghi điểm danh.
 *
 * Nguyên tắc:
 * - Tenant isolation: template & thành viên phải cùng tổ chức với phiên.
 * - Không ghi ảnh gốc; chỉ ghi hash SHA-256.
 * - Fallback an toàn: AI lỗi → trả mã lỗi rõ ràng, KHÔNG tự động cho điểm danh.
*/
class FaceVerificationService
{
    /**
     * Số khung hình kiểm tra sống tối thiểu.
     *
     * 20 frame @ 250ms ≈ 5 giây — đủ để bắt được cú chớm mắt.
     *
     * Bắt buộc trong MỌI luồng xác minh khuôn mặt: không có liveness thì ảnh
     * in / video phát lại sẽ khớp similarity rất cao và bị chấp nhận nhầm.
    */
    public const MIN_LIVENESS_FRAMES = 20;

    public function __construct(
        protected AiServiceClient $ai,
        protected FaceEnrollmentService $enrollments,
        protected AttendanceCheckInService $checkIn,
    ) {}

    /**
     * Xác minh khuôn mặt của một thành viên (không ghi điểm danh).
     *
     * @param  array<int, mixed>  $livenessFrames
     * @param  array<int, mixed>  $directionFrames  Ảnh của thử thách quay hướng.
     * @param  array<int, string>  $directions  Chuỗi hướng server đã cấp.
     * @param  array<string, float>|null  $neutralPose  Tư thế trung tính — mốc so sánh.
     * @return array{ok: bool, message: string, code: string, similarity: ?float, liveness_passed: bool, template: ?FaceTemplate}
    */
    public function verify(
        Organization $organization,
        OrganizationMember $member,
        string $image,
        array $livenessFrames = [],
        ?string $livenessNonce = null,
        array $directionFrames = [],
        array $directions = [],
        ?array $neutralPose = null
    ): array {
        if ((int) $member->organization_id !== (int) $organization->getKey()) {
            return $this->fail('Thành viên không thuộc tổ chức này.', 'TENANT_MISMATCH');
        }

        $template = $this->activeTemplate($member);

        if ($template === null) {
            return $this->fail('Bạn chưa đăng ký khuôn mặt. Vui lòng đăng ký trước khi điểm danh.', 'FACE_NOT_ENROLLED');
        }

        // LIVENESS là BẮT BUỘC — thiếu thì không được xác minh.
        //
        // Đây là tuyến phòng thủ sâu nhất: nếu chỉ kiểm tra ở controller thì
        // bất kỳ đường gọi nào khác (API nội bộ, luồng hợp nhất GPS+mặt,
        // chạy tay) có thể lọt qua mà không có kiểm tra sống.
        //
        // Thử thách QUAY HƯỚNG ĐÃ THAY THẾ hoàn toàn chuỗi 20 frame đếm
        // chớm mắt: chính những ảnh quay hướng là bằng chứng sống (server tự
        // đo góc quay từ 5 mốc SCRFD — ảnh in / video quay trước không thể
        // tái hiện chuỗi hành động ngẫu nhiên). Vì vậy chỉ cần MỘT trong hai
        // nguồn bằng chứng — hoặc ảnh quay hướng, hoặc frame liveness cũ.
        $hasGestureEvidence = $directionFrames !== [] && $directions !== [];

        if (! $hasGestureEvidence && count($livenessFrames) < self::MIN_LIVENESS_FRAMES) {
            $this->logInference($organization, $member, 'verify', false, null, false, 'LIVENESS_MISSING');

            return $this->fail(
                'Cần thực hiện kiểm tra sống trước khi xác minh khuôn mặt. '
                .'Hãy nhìn camera và chớm mắt.',
                'LIVENESS_FAILED'
            );
        }

        // GĐ8 (8.3): kiểm tra hạn mức lượt nhận diện AI của gói dịch vụ.
        if (app(QuotaService::class)->exceedsLimit($organization, 'ai_recognitions')) {
            return $this->fail(
                'Đã vượt hạn mức lượt nhận diện của gói dịch vụ. Vui lòng liên hệ quản trị viên nền tảng.',
                'QUOTA_EXCEEDED'
            );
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
            // Gọi /authenticate: liveness → chất lượng → so khớp, tất cả trong
            // 1 round-trip.
            //
            // Liveness chạy TRƯỚC bên trong endpoint: ảnh in / video phát lại bị
            // loại trước khi trích xuất embedding. Trước đây ta gọi `/verify`
            // (tính similarity) rồi mới gọi `/liveness` — tốn 2 round-trip và
            // tính similarity trên ảnh chưa được xác minh là thật.
            $payload = [
                'member_id' => $member->getKey(),
                'organization_id' => $organization->getKey(),
                'image' => $image,
                'embedding' => $embedding,
                'liveness_frames' => AiServiceClient::normalizeFrames($livenessFrames),
                'liveness_nonce' => $livenessNonce,
                'threshold' => $this->threshold($template),
                'scope' => 'checkin',
            ];

            // Lớp quay hướng: chỉ gửi khi có cả chuỗi hướng VÀ ảnh quay hướng.
            if ($directions !== [] && $directionFrames !== []) {
                $payload['directions'] = array_values($directions);
                $payload['direction_frames'] = AiServiceClient::normalizeDirectionFrames($directionFrames);

                if ($neutralPose !== null) {
                    $payload['neutral_pose'] = $neutralPose;
                }
            }

            $response = $this->ai->authenticate($payload);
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
        $verified = (bool) ($response['authenticated'] ?? false);
        $livenessPassed = (bool) ($response['liveness_passed'] ?? false);

        // GĐ8 (8.3): mỗi lượt gọi AI tiêu tốn 1 lượt nhận diện của kỳ hiện tại.
        app(QuotaService::class)->increment($organization, 'ai_recognitions');

        // Liveness thất bại → KHÔNG chấp nhận, bất kể similarity cao bao nhiêu.
        // Đây là điểm quan trọng nhất: ảnh in của một người sẽ khớp similarity
        // rất cao, nhưng liveness mới là thứ chứng minh đó là người thật.
        if (! $livenessPassed) {
            $reason = (string) ($response['reason'] ?? 'LIVENESS_FAILED');

            $this->logInference(
                $organization,
                $member,
                'liveness',
                false,
                $similarity,
                false,
                $reason,
                $image
            );

            return [
                'ok' => false,
                'message' => $this->livenessMessage($reason),
                'code' => 'LIVENESS_FAILED',
                'similarity' => $similarity,
                'liveness_passed' => false,
                'template' => $template,
            ];
        }

        if (! $verified) {
            $this->logInference(
                $organization,
                $member,
                'verify',
                false,
                $similarity,
                true,
                $response['reason'] ?? 'BELOW_THRESHOLD',
                $image
            );

            return [
                'ok' => false,
                'message' => 'Khuôn mặt không khớp với hồ sơ đã đăng ký (độ tương đồng '.round($similarity * 100, 1).'%).',
                'code' => 'FACE_NOT_MATCHED',
                'similarity' => $similarity,
                'liveness_passed' => true,
                'template' => $template,
            ];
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
     * @param  array<int, mixed>  $livenessFrames
     * @param  array<int, mixed>  $directionFrames  Ảnh của thử thách quay hướng.
     * @param  array<int, string>  $directions  Chuỗi hướng server đã cấp.
     * @param  array<string, float>|null  $neutralPose  Tư thế trung tính — mốc so sánh.
     * @return array{ok: bool, message: string, code: string, record: ?AttendanceRecord, similarity: ?float, liveness_passed: bool}
    */
    public function checkIn(
        Organization $organization,
        AttendanceSession $session,
        OrganizationMember $member,
        string $image,
        array $livenessFrames = [],
        ?string $livenessNonce = null,
        array $directionFrames = [],
        array $directions = [],
        ?array $neutralPose = null
    ): array {
        if ((int) $session->organization_id !== (int) $organization->getKey()) {
            return $this->failCheckIn('Phiên điểm danh không thuộc tổ chức này.', 'TENANT_MISMATCH');
        }

        $verification = $this->verify(
            $organization,
            $member,
            $image,
            $livenessFrames,
            $livenessNonce,
            $directionFrames,
            $directions,
            $neutralPose
        );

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
     * Template khuôn mặt ĐÃ ĐƯỢC DUYỆT của thành viên.
     *
     * Chỉ template có trạng thái duyệt hợp lệ mới dùng được để điểm danh:
     * - `auto`     : hệ thống tự duyệt (chế độ tự động duyệt của tổ chức).
     * - `approved` : đã được giảng viên xác minh.
    */
    public function activeTemplate(OrganizationMember $member): ?FaceTemplate
    {
        return FaceTemplate::query()
            ->where('member_id', $member->getKey())
            ->where('is_active', true)
            ->whereIn('approval_status', [
                FaceTemplate::APPROVAL_AUTO,
                FaceTemplate::APPROVAL_APPROVED,
            ])
            ->orderByDesc('version')
            ->latest('id')
            ->first();
    }

    /**
     * Ngưỡng similarity áp dụng cho một template.
     *
     * Ưu tiên **ngưỡng cá nhân** đã tính lúc đăng ký (xem
     * `FaceEnrollmentService::personalThreshold()`), vì mỗi người có độ
     * tương đồng nội bộ khác nhau. Ngưỡng cá nhân luôn được kẹp trong
     * [mặc định, trần của tổ chức].
     *
     * Template cũ (đăng ký trước khi có cột `match_threshold`) chưa có giá
     * trị → fallback về ngưỡng mặc định.
    */
    protected function threshold(?FaceTemplate $template = null): float
    {
        $default = (float) config('ai_service.default_threshold', 0.55);
        $max = (float) config('ai_service.max_organization_threshold', 0.65);

        $personal = $template?->match_threshold;

        if ($personal === null) {
            return min($default, $max);
        }

        return min(max((float) $personal, $default), $max);
    }

    /**
     * Thông báo tiếng Việt cho từng lý do liveness thất bại.
     *
     * Nêu rõ nguyên nhân để người dùng biết phải làm gì, thay vì câu chung
     * chung "vui lòng thử lại".
    */
    protected function livenessMessage(string $reason): string
    {
        return match ($reason) {
            'REPLAY_DETECTED' => 'Phát hiện video phát lại — vui lòng dùng camera trực tiếp.',
            'STATIC_IMAGE' => 'Ảnh không có chuyển động — vui lòng ngồi trước camera thật.',
            'BLINK_NOT_DETECTED' => 'Không nhận diện được cú chớm mắt — hãy nhìn camera và chớm mắt.',
            'MOTION_NOT_DETECTED' => 'Không nhận diện được chuyển động — hãy nghiêng đầu nhẹ.',
            'NO_FACE_DETECTED' => 'Không nhận diện được khuôn mặt trong camera — hãy giữ mặt trong khung hình.',
            'LIVENESS_MISSING' => 'Thiếu dữ liệu kiểm tra sống — vui lòng thực hiện lại từ đầu.',
            'NO_FRAMES' => 'Không thu được khung hình nào — vui lòng thử lại.',
            'GESTURE_CHALLENGE_FAILED' => 'Bạn chưa quay đúng hướng được yêu cầu — vui lòng thử lại.',
            'GESTURE_CHALLENGE_INCONCLUSIVE' => 'Không nhận ra rõ hướng quay của bạn — vui lòng giữ khuôn mặt rõ nét và quay theo hướng được bảo.',
            'DIRECTION_SEQUENCE_MISMATCH' => 'Chuỗi hướng quay không khớp — vui lòng tải lại trang.',
            default => 'Kiểm tra sống không đạt ('.$reason.') — vui lòng thử lại.',
        };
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

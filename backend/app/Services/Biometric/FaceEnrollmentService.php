<?php

namespace App\Services\Biometric;

use App\Models\FaceEnrollment;
use App\Models\FaceTemplate;
use App\Models\Organization;
use App\Models\OrganizationMember;
use App\Notifications\FaceEnrollmentNotification;
use App\Services\Ai\AiServiceClient;
use App\Services\Ai\AiServiceException;
use App\Services\Ai\AiServiceUnavailableException;
use App\Services\Organization\AvatarService;
use App\Services\Subscription\QuotaService;
use App\Services\Subscription\StorageQuotaService;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;

/**
 * Quy trình đăng ký khuôn mặt (Giai đoạn 4 — hạng mục 4.6).
 *
 * Luồng:
 * 1. Thành viên chụp N mẫu ảnh (tối thiểu `min_samples`).
 * 2. Mỗi mẫu được gửi lên AI service để trích xuất embedding.
 * 3. Các embedding hợp lệ được **gộp bằng trung vị theo từng chiều**
 * thành một vector mẫu (bền hơn trung bình: mẫu lạc lõang bị loại bỏ).
 * Trước khi gộp, các mẫu phải **nhất quán** với nhau (mọi cặp mẫu đều
 * tương đồng trên ngưỡng) — nếu không thì đăng ký thất bại.
 * 4. Vector mẫu được mã hóa AES-256-GCM rồi lưu vào `face_templates`.
 *
 * Nguyên tắc:
 * - Không bao giờ lưu ảnh gốc trong DB; chỉ lưu hash để tra cứu vụ việc.
 * - Mọi lần thử đều ghi vào `face_enrollments` + `biometric_access_logs`.
 * - Thành viên phải thuộc đúng tổ chức (cô lập tenant).
*/
class FaceEnrollmentService
{
    public function __construct(
        protected AiServiceClient $ai,
        protected EmbeddingCipher $cipher,
        protected AvatarService $avatars,
        protected FaceApprovalService $approvals,
        protected FaceSampleService $samples,
        protected QuotaService $quotas,
        protected StorageQuotaService $storage,
    ) {}

    /**
     * Đăng ký khuôn mặt bằng thử thách QUAY HƯỚNG (gesture) — 1 round-trip.
     *
     * Đây là luồng đăng ký CHÍNH. Không cần chụp ảnh riêng, không cần đếm
     * chớm mắt: client chỉ cần làm theo chuỗi hướng server cấp (ngẩng lên /
     * cúi xuống / quay trái / quay phải) và chụp ảnh riêng cho từng hướng —
     * chính những ảnh đó được dùng làm ảnh đăng ký.
     *
     * Phía server siết chặt (xem `POST /api/v1/enroll/gesture`):
     * - gesture challenge phải PASS (đúng hướng, đo từ 5 mốc SCRFD);
     * - mỗi ảnh phải rõ khuôn mặt (chất lượng đạt);
     * - các ảnh phải nhất quán với nhau (cùng một người).
     *
     * @param  array<int, mixed>  $directionFrames  Ảnh chụp riêng cho từng hướng.
     * @param  array<int, string>  $directions  Chuỗi hướng server đã cấp.
     * @param  string|null  $livenessNonce  Nonce của phiên (dùng một lần).
     * @param  array<string, float>|null  $neutralPose  Tư thế trung tính của
     * người dùng (số đo khi nhìn thẳng) — mốc so sánh góc quay.
     * @return array{ok: bool, message: string, code: string, template: ?FaceTemplate, enrollment: ?FaceEnrollment, approval_status?: string, auto_approved?: bool}
    */
    public function enrollFromGesture(
        Organization $organization,
        OrganizationMember $member,
        array $directionFrames,
        array $directions = [],
        ?string $livenessNonce = null,
        ?array $neutralPose = null,
    ): array {
        if ((int) $member->organization_id !== (int) $organization->getKey()) {
            return $this->fail('Thành viên không thuộc tổ chức này.', 'TENANT_MISMATCH');
        }

        if ($directionFrames === []) {
            return $this->fail('Không có ảnh nào để đăng ký.', 'NO_FRAMES');
        }

        if ($directions === []) {
            return $this->fail('Thiếu chuỗi hướng thử thách.', 'NO_DIRECTION_SEQUENCE');
        }

        // Hạn mức lượt đăng ký khuôn mặt theo tháng của gói dịch vụ.
        if (! $this->withinEnrollmentQuota($organization)) {
            return $this->fail(
                'Đã vượt hạn mức đăng ký khuôn mặt của gói dịch vụ trong tháng này. '
                .'Vui lòng liên hệ quản trị viên nền tảng để nâng cấp gói.',
                'QUOTA_EXCEEDED'
            );
        }

        // Hạn mức dung lượng lưu trữ của gói dịch vụ.
        if (! $this->withinStorageQuota($organization)) {
            return $this->fail(
                'Đã vượt hạn mức dung lượng lưu trữ của gói dịch vụ. '
                .'Vui lòng liên hệ quản trị viên nền tảng để nâng cấp gói.',
                'STORAGE_QUOTA_EXCEEDED'
            );
        }

        $enrollment = FaceEnrollment::query()->create([
            'organization_id' => $organization->getKey(),
            'member_id' => $member->getKey(),
            'status' => 'processing',
            'model_name' => config('ai_service.model_name'),
            'sample_count' => count($directionFrames),
        ]);

        try {
            $response = $this->ai->enrollGesture([
                'member_id' => $member->getKey(),
                'organization_id' => $organization->getKey(),
                'direction_frames' => AiServiceClient::normalizeDirectionFrames($directionFrames),
                'directions' => array_values($directions),
                'liveness_nonce' => $livenessNonce,
                'neutral_pose' => $neutralPose,
            ]);
        } catch (AiServiceUnavailableException $e) {
            return $this->failEnrollment(
                $enrollment,
                $organization,
                $member,
                'AI service xử lý quá lâu — vui lòng thử lại để bắt đầu phiên kiểm tra sống mới.',
                'AI_UNAVAILABLE'
            );
        } catch (AiServiceException $e) {
            $code = $e->errorCode();

            // Thử thách quay hướng thất bại → chính xác là gian lận hoặc ảnh/video.
            $message = match ($code) {
                'GESTURE_CHALLENGE_FAILED' => 'Bạn chưa quay đúng hướng được yêu cầu — vui lòng thử lại.',
                'GESTURE_CHALLENGE_INCONCLUSIVE' => 'Không nhận ra rõ hướng quay của bạn — vui lòng giữ khuôn mặt rõ nét và quay theo hướng được bảo.',
                'DIRECTION_SEQUENCE_MISMATCH' => 'Chuỗi hướng quay không khớp — vui lòng tải lại trang.',
                'INVALID_GESTURE_CHALLENGE' => 'Thử thách quay hướng không còn hiệu lực — vui lòng tải lại trang.',
                'INSUFFICIENT_SAMPLES' => 'Chỉ đọc rõ khuôn mặt ở vài ảnh — vui lòng giữ khuôn mặt rõ nét, đủ sáng và ổn định trước camera.',
                'INCONSISTENT_SAMPLES' => 'Các ảnh không khớp nhau — vui lòng giữ yên khuôn mặt trong lúc quay hướng.',
                // Nonce dùng MỘT lần. Nếu request trước đã timeout ở tầng
                // mạng (server vẫn xử lý xong và tiêu thụ nonce), lần gọi
                // này bị từ chối. Người dùng cần lấy phiên MỚI → bấm lại.
                'INVALID_LIVENESS_SESSION' => 'Phiên kiểm tra sống đã hết hạn — vui lòng bấm lại để bắt đầu phiên mới.',
                default => $e->getMessage() !== '' ? $e->getMessage() : 'Không đăng ký được khuôn mặt — vui lòng thử lại.',
            };

            return $this->failEnrollment($enrollment, $organization, $member, $message, $code);
        }

        $embedding = $response['embedding'] ?? null;

        if (! is_array($embedding) || $embedding === []) {
            return $this->failEnrollment(
                $enrollment,
                $organization,
                $member,
                'Không đăng ký được khuôn mặt — vui lòng thử lại.',
                'ENROLL_FAILED'
            );
        }

        $qualityScore = (float) ($response['quality_score'] ?? 0);
        $croppedSample = is_string($response['cropped_image'] ?? null)
            ? ($response['cropped_image'] ?? '')
            : '';

        // Ngưỡng khớp CÁ NHÂN — dùng độ tương đồng nội bộ giữa các frame
        // đã đăng ký (AI service trả về từng embedding riêng lẻ).
        $sampleEmbeddings = $response['sample_embeddings'] ?? [];
        $sampleEmbeddings = is_array($sampleEmbeddings) ? $sampleEmbeddings : [];

        $matchThreshold = $this->personalThreshold($sampleEmbeddings ?: [$embedding]);

        // Template cũ bị ẩn (không xoá hẳn) vì cần giữ `version` & liên kết
        // lịch sử duyệt — nhưng file ẢNH của nó phải được dọn, nếu không
        // mỗi lần đăng ký lại sẽ để lại ảnh khuôn mặt cũ nằm trên ổ đĩa.
        $previousTemplates = FaceTemplate::query()
            ->where('member_id', $member->getKey())
            ->where('is_active', true)
            ->get();

        $template = DB::transaction(function () use ($organization, $member, $embedding, $qualityScore, $enrollment, $croppedSample, $matchThreshold): FaceTemplate {
            FaceTemplate::query()
                ->where('member_id', $member->getKey())
                ->where('is_active', true)
                ->update([
                    'is_active' => false,
                    'approval_status' => FaceTemplate::APPROVAL_NONE,
                ]);

            $version = (int) FaceTemplate::query()
                ->where('member_id', $member->getKey())
                ->max('version') + 1;

            $template = new FaceTemplate([
                'organization_id' => $organization->getKey(),
                'member_id' => $member->getKey(),
                'model_name' => config('ai_service.model_name'),
                'embedding_size' => count($embedding),
                'quality_score' => round($qualityScore, 4),
                'match_threshold' => $matchThreshold,
                'liveness_passed' => true,
                'version' => $version,
                'is_active' => true,
                'approval_status' => FaceTemplate::APPROVAL_NONE,
            ]);

            $template->save();

            $template->forceFill([
                'embedding' => $this->cipher->encrypt(
                    $embedding,
                    $this->cipher->aadFor(
                        (int) $organization->getKey(),
                        (int) $member->getKey(),
                        (int) $template->getKey()
                    )
                ),
            ])->save();

            if ($croppedSample !== '') {
                try {
                    $previewPath = $this->samples->store($organization, $member, $croppedSample);

                    if ($previewPath !== null) {
                        $template->forceFill(['preview_path' => $previewPath])->save();
                    }
                } catch (\Throwable $e) {
                    Log::warning('Không lưu được ảnh xem trước khuôn mặt.', [
                        'member_id' => $member->getKey(),
                        'error' => $e->getMessage(),
                    ]);
                }
            }

            $enrollment->forceFill([
                'status' => 'success',
                'face_template_id' => $template->getKey(),
                'quality_score' => $template->quality_score,
                'liveness_passed' => true,
            ])->save();

            return $template;
        });

        // Dọn file ảnh của template cũ bị thay thế.
        $newPreviewPath = $template->preview_path;

        foreach ($previousTemplates as $oldTemplate) {
            if (
                is_string($oldTemplate->preview_path)
                && $oldTemplate->preview_path !== ''
                && $oldTemplate->preview_path !== $newPreviewPath
            ) {
                $this->samples->forget($oldTemplate->preview_path);
            }
        }

        // Bước tự đánh giá chất lượng & quyết định trạng thái duyệt.
        $approval = $this->approvals->evaluateAuto($organization, $member, $template);

        $member->forceFill([
            'face_status' => $approval['auto_approved'] ? 'enrolled' : 'pending',
            'face_enrolled_at' => now(),
        ])->save();

        $this->countEnrollment($organization);

        $this->logAccess($organization, $member, 'enroll', 'success', [
            'template_id' => $template->getKey(),
            'samples' => count($directionFrames),
            'method' => 'gesture_challenge',
            'approval_status' => $approval['status'],
        ]);

        if (! $approval['auto_approved']) {
            $this->notifyPending($organization, $member, $template);
        }

        // Tự động dùng ảnh khuôn mặt đã cắt chuẩn ArcFace làm ảnh đại diện
        // (nếu tổ chức đang bật cờ `avatar_auto_from_face`). Ảnh được lưu ở
        // disk riêng, tách khỏi `face_templates` — và có thể xoá bất cứ lúc nào.
        //
        // Dùng `cropped_image` (ảnh đã cắt sát khuôn mặt theo chuẩn ArcFace)
        // thay vì frame thô — nhất quán với luồng `enroll()` cũ.
        if ($croppedSample !== '') {
            try {
                $this->avatars->fromFaceCapture($organization, $member, $croppedSample);
            } catch (\Throwable $e) {
                // Lỗi lưu avatar KHÔNG được làm hỏng quy trình đăng ký.
                Log::warning('Không lưu được ảnh đại diện từ ảnh chụp khuôn mặt.', [
                    'member_id' => $member->getKey(),
                    'error' => $e->getMessage(),
                ]);
            }
        }

        return [
            'ok' => true,
            'message' => $approval['auto_approved']
                ? 'Đăng ký khuôn mặt thành công.'
                : 'Đã đăng ký — đang chờ giảng viên xác minh.',
            'code' => 'OK',
            'template' => $template,
            'enrollment' => $enrollment,
            // Trạng thái duyệt — controller đọc 2 key này để báo cho
            // sinh viên biết đã duyệt hay còn chờ. Thiếu chúng → UI luôn
            // hiện "chờ giảng viên duyệt" dù chế độ tự động duyệt đã OK.
            'approval_status' => $approval['status'],
            'auto_approved' => $approval['auto_approved'],
        ];
    }

    /**
     * Ghi nhận thất bại của quy trình đăng ký.
     *
     * @return array{ok: bool, message: string, code: string, template: null, enrollment: ?FaceEnrollment}
    */
    protected function failEnrollment(
        FaceEnrollment $enrollment,
        Organization $organization,
        OrganizationMember $member,
        string $message,
        string $code,
    ): array {
        $enrollment->forceFill([
            'status' => 'failed',
            'failure_reason' => $code,
        ])->save();

        $this->logAccess($organization, $member, 'enroll', 'failed', ['reason' => $code]);

        return $this->fail($message, $code);
    }

    /**
     * Đăng ký khuôn mặt cho một thành viên (luồng cũ — nhiều ảnh riêng).
     *
     * @param  array<int, string>  $samples  Danh sách ảnh base64.
     * @param  array<int, mixed>  $livenessFrames  Chuỗi frame liveness (tuỳ chọn).
     * @param  array<int, mixed>  $directionFrames  Ảnh của thử thách quay hướng.
     * @param  array<int, string>  $directions  Chuỗi hướng server đã cấp.
     * @return array{ok: bool, message: string, code: string, template: ?FaceTemplate, enrollment: ?FaceEnrollment, approval_status?: string, auto_approved?: bool}
    */
    public function enroll(
        Organization $organization,
        OrganizationMember $member,
        array $samples,
        array $livenessFrames = [],
        ?string $livenessNonce = null,
        array $directionFrames = [],
        array $directions = []
    ): array {
        // Lớp cách ly tenant: thành viên phải thuộc tổ chức đang xử lý.
        if ((int) $member->organization_id !== (int) $organization->getKey()) {
            return $this->fail('Thành viên không thuộc tổ chức này.', 'TENANT_MISMATCH');
        }

        $minSamples = (int) config('ai_service.enroll.min_samples', 3);
        $maxSamples = (int) config('ai_service.enroll.max_samples', 5);

        // Hạn mức lượt đăng ký khuôn mặt theo tháng của gói dịch vụ.
        if (! $this->withinEnrollmentQuota($organization)) {
            return $this->fail(
                'Đã vượt hạn mức đăng ký khuôn mặt của gói dịch vụ trong tháng này. '
                .'Vui lòng liên hệ quản trị viên nền tảng để nâng cấp gói.',
                'QUOTA_EXCEEDED'
            );
        }

        // Hạn mức dung lượng lưu trữ của gói dịch vụ.
        if (! $this->withinStorageQuota($organization)) {
            return $this->fail(
                'Đã vượt hạn mức dung lượng lưu trữ của gói dịch vụ. '
                .'Vui lòng liên hệ quản trị viên nền tảng để nâng cấp gói.',
                'STORAGE_QUOTA_EXCEEDED'
            );
        }

        if (count($samples) < $minSamples) {
            return $this->fail(
                "Cần ít nhất {$minSamples} ảnh để đăng ký khuôn mặt (bạn đã gửi ".count($samples).' ảnh).',
                'INSUFFICIENT_SAMPLES'
            );
        }

        if (count($samples) > $maxSamples) {
            $samples = array_slice($samples, 0, $maxSamples);
        }

        $enrollment = FaceEnrollment::query()->create([
            'organization_id' => $organization->getKey(),
            'member_id' => $member->getKey(),
            'status' => 'processing',
            'model_name' => config('ai_service.model_name'),
            'sample_count' => count($samples),
        ]);

        $embeddings = [];
        $qualityScores = [];
        $livenessPassed = false;
        $lastError = null;

        // Ảnh khuôn mặt ĐÃ CẮT CHUẨN ArcFace mà AI service trả về.
        //
        // Đây chính là ảnh dùng để sinh embedding — giảng viên xác minh sẽ
        // nhìn thấy đúng khuôn mặt hệ thống đã ghi nhận, thay vì toàn bộ
        // khung hình camera (mặt nhỏ, nền, tay che...).
        $croppedSample = null;

        // Liveness được gọi RIÊNG (endpoint /liveness) thay vì nhúng vào
        // payload /enroll. Lý do:
        //  1. Payload /enroll sẽ rất nặng (20 frame base64 ≈ 1MB) → dễ timeout.
        //  2. Băm chống-replay: gửi cùng một chuỗi frame cho nhiều mẫu sẽ khiến
        //     các lần sau bị đánh dấu REPLAY_DETECTED oan.
        //  3. Khi liveness fail, việc trích xuất embedding vẫn phải tiếp tục
        //     được để người dùng không phải chụp lại toàn bộ.
        if ($livenessFrames !== []) {
            $livenessPassed = $this->evaluateLiveness(
                $organization,
                $member,
                $livenessFrames,
                'enroll',
                $livenessNonce,
                $directionFrames,
                $directions
            );
        }

        foreach ($samples as $index => $sample) {
            try {
                $response = $this->ai->enroll([
                    'member_id' => $member->getKey(),
                    'organization_id' => $organization->getKey(),
                    'image' => $sample,
                ]);
            } catch (AiServiceException $e) {
                $lastError = $e->errorCode();

                // Ảnh lỗi chất lượng không làm hỏng cả quy trình — bỏ qua mẫu đó.
                if (in_array($lastError, ['LOW_QUALITY', 'NO_FACE_DETECTED', 'TOO_MANY_FACES', 'INVALID_IMAGE'], true)) {
                    $this->logAccess($organization, $member, 'enroll', 'failed', [
                        'sample_index' => $index,
                        'reason' => $lastError,
                    ]);

                    continue;
                }

                $enrollment->forceFill([
                    'status' => 'failed',
                    'failure_reason' => $lastError,
                ])->save();

                $this->logAccess($organization, $member, 'enroll', 'failed', ['reason' => $lastError]);

                return $this->fail($e->getMessage(), $lastError);
            } catch (AiServiceUnavailableException $e) {
                Log::error('AI service không khả dụng khi đăng ký khuôn mặt.', [
                    'member_id' => $member->getKey(),
                    'error' => $e->getMessage(),
                ]);

                // Giữ mã lỗi gốc của AI service (vd INTERNAL_ERROR) để quản
                // trị viên chẩn đoán được nguyên nhân.
                $code = $e->errorCode() !== 'AI_UNAVAILABLE' ? $e->errorCode() : 'AI_UNAVAILABLE';

                $enrollment->forceFill([
                    'status' => 'failed',
                    'failure_reason' => $code,
                ])->save();

                $this->logAccess($organization, $member, 'enroll', 'failed', ['reason' => $code]);

                return $this->fail(
                    'Dịch vụ nhận diện đang không khả dụng — vui lòng thử lại sau.',
                    $code
                );
            } catch (\Throwable $e) {
                Log::error('AI service không phản hồi khi đăng ký khuôn mặt.', [
                    'member_id' => $member->getKey(),
                    'error' => $e->getMessage(),
                ]);

                $enrollment->forceFill([
                    'status' => 'failed',
                    'failure_reason' => 'AI_UNAVAILABLE',
                ])->save();

                $this->logAccess($organization, $member, 'enroll', 'failed', ['reason' => 'AI_UNAVAILABLE']);

                return $this->fail(
                    'Dịch vụ nhận diện đang không khả dụng — vui lòng thử lại sau.',
                    'AI_UNAVAILABLE'
                );
            }

            $embedding = $response['embedding'] ?? null;

            if (! is_array($embedding) || $embedding === []) {
                continue;
            }

            $embeddings[] = array_map(static fn ($value): float => (float) $value, $embedding);
            $qualityScores[] = (float) ($response['quality_score'] ?? 0);

            // Giữ ảnh crop của mẫu TỐT NHẤT (chất lượng cao nhất).
            if ($croppedSample === null) {
                $cropped = $response['cropped_image'] ?? '';

                if (is_string($cropped) && $cropped !== '') {
                    $croppedSample = $cropped;
                }
            }
        }

        if (count($embeddings) < $minSamples) {
            $reason = $lastError ?? 'INSUFFICIENT_SAMPLES';

            $enrollment->forceFill([
                'status' => 'failed',
                'failure_reason' => $reason,
            ])->save();

            $this->logAccess($organization, $member, 'enroll', 'failed', ['reason' => $reason]);

            return $this->fail(
                'Chỉ trích xuất được '.count($embeddings)." mẫu hợp lệ (cần {$minSamples}). Vui lòng chụp lại với ánh sáng tốt hơn.",
                $reason
            );
        }

        $averaged = $this->medianEmbedding($embeddings);

        // B3 — Kiểm tra tính nhất quán giữa các mẫu.
        //
        // Nếu một mẫu lạc lõang (mặt bị che, chụp sai góc, chụp nhầm người)
        // thì template gộp sẽ bị lệch → điểm danh sai. Ta đòi mọi cặp mẫu
        // phải tương đồng trên ngưỡng tối thiểu; nếu không đạt → bắt chụp lại.
        $consistency = $this->consistency($embeddings);

        if (! $consistency['ok']) {
            $enrollment->forceFill([
                'status' => 'failed',
                'failure_reason' => 'INCONSISTENT_SAMPLES',
            ])->save();

            $this->logAccess($organization, $member, 'enroll', 'failed', [
                'reason' => 'INCONSISTENT_SAMPLES',
                'min_similarity' => $consistency['min_similarity'],
            ]);

            return $this->fail(
                'Các ảnh bạn gửi không nhất quán với nhau (có thể bị che mặt hoặc chụp sai góc). '
                .'Vui lòng chụp lại với khuôn mặt rõ ràng và đủ sáng.',
                'INCONSISTENT_SAMPLES'
            );
        }

        // B5 — Liveness mạnh lúc đăng ký.
        //
        // Nếu tổ chức yêu cầu liveness mạnh (bắt buộc lớp hình học chống
        // ảnh in) thì đăng ký chỉ được chấp nhận khi liveness đạt hoàn toàn.
        if (config('ai_service.enroll.require_strong_liveness', true) && ! $livenessPassed) {
            $enrollment->forceFill([
                'status' => 'failed',
                'failure_reason' => 'LIVENESS_FAILED',
            ])->save();

            $this->logAccess($organization, $member, 'enroll', 'failed', [
                'reason' => 'LIVENESS_FAILED',
            ]);

            return $this->fail(
                'Kiểm tra sống không đạt — vui lòng chụp lại với khuôn mặt rõ ràng, chớm mắt và hơi nghiêng đầu.',
                'LIVENESS_FAILED'
            );
        }

        // Ngưỡng khớp CÁ NHÂN cho thành viên này.
        //
        // Tính từ độ tương đồng nội bộ giữa các mẫu đã đăng ký: nếu bản
        // thân của họ đã khớp nhau ở mức 0.72 thì mức 0.55 khi điểm danh là
        // quá dễ (nhầm người khác giống mặt). Ngược lại nếu chỉ khớp 0.58
        // thì ngưỡng 0.55 cũng quá chặt (từ chối chính họ).
        $matchThreshold = $this->personalThreshold($embeddings);

        // Template cũ bị ẩn (không xoá hẳn) vì cần giữ `version` và
        // liên kết lịch sử duyệt — nhưng file ẢNH của nó phải được
        // dọn, nếu không mỗi lần đăng ký lại sẽ để lại ảnh khuôn mặt
        // cũ nằm trên ổ đĩa.
        $previousTemplates = collect();

        $template = DB::transaction(function () use ($organization, $member, $averaged, $qualityScores, $livenessPassed, $enrollment, $croppedSample, $matchThreshold, &$previousTemplates): FaceTemplate {
            $previousTemplates = FaceTemplate::query()
                ->where('member_id', $member->getKey())
                ->where('is_active', true)
                ->get();

            FaceTemplate::query()
                ->where('member_id', $member->getKey())
                ->where('is_active', true)
                ->update([
                    'is_active' => false,
                    'approval_status' => FaceTemplate::APPROVAL_NONE,
                ]);

            // Phiên bản tăng dần theo số lần đăng ký.
            $version = (int) FaceTemplate::query()
                ->where('member_id', $member->getKey())
                ->max('version') + 1;

            $template = new FaceTemplate([
                'organization_id' => $organization->getKey(),
                'member_id' => $member->getKey(),
                'model_name' => config('ai_service.model_name'),
                'embedding_size' => count($averaged),
                'quality_score' => round(array_sum($qualityScores) / max(count($qualityScores), 1), 4),
                'match_threshold' => $matchThreshold,
                'liveness_passed' => $livenessPassed,
                'version' => $version,
                'is_active' => true,
                // Trạng thái duyệt sẽ được quyết định ở bước hệ thống tự đánh giá
                // (`FaceApprovalService::evaluateAuto`).
                'approval_status' => FaceTemplate::APPROVAL_NONE,
            ]);

            $template->save();

            // Mã hoá embedding với AAD gắn với chính template này.
            $template->forceFill([
                'embedding' => $this->cipher->encrypt(
                    $averaged,
                    $this->cipher->aadFor((int) $organization->getKey(), (int) $member->getKey(), (int) $template->getKey())
                ),
            ])->save();

            // Lưu ẢNH KHUÔN MẶT ĐÃ CẮT CHUẨN ArcFace để giảng viên xác minh
            // nhìn thấy đúng khuôn mặt hệ thống đã sinh embedding.
            if (is_string($croppedSample) && $croppedSample !== '') {
                try {
                    $previewPath = $this->samples->store($organization, $member, $croppedSample);

                    if ($previewPath !== null) {
                        $template->forceFill(['preview_path' => $previewPath])->save();
                    }
                } catch (\Throwable $e) {
                    // Lỗi lưu ảnh xem trước KHÔNG làm hỏng quy trình đăng ký.
                    Log::warning('Không lưu được ảnh xem trước khuôn mặt.', [
                        'member_id' => $member->getKey(),
                        'error' => $e->getMessage(),
                    ]);
                }
            }

            $enrollment->forceFill([
                'status' => 'success',
                'face_template_id' => $template->getKey(),
                'quality_score' => $template->quality_score,
                'liveness_passed' => $livenessPassed,
            ])->save();

            return $template;
        });

        // Dọn file ảnh của template CŨ bị thay thế.
        //
        // Lưu ý: file ảnh của template mới được ghi đè cùng đường dẫn
        // (`face-samples/{org}/{member}.jpg`) nên chỉ cần dọn ảnh của
        // template cũ KHÁC đường dẫn — tránh xoá nhầm ảnh vừa lưu.
        $newPreviewPath = $template->preview_path;

        foreach ($previousTemplates as $oldTemplate) {
            if (
                is_string($oldTemplate->preview_path)
                && $oldTemplate->preview_path !== ''
                && $oldTemplate->preview_path !== $newPreviewPath
            ) {
                $this->samples->forget($oldTemplate->preview_path);
            }

            if (
                is_string($oldTemplate->image_ref)
                && $oldTemplate->image_ref !== ''
                && $oldTemplate->image_ref !== $newPreviewPath
            ) {
                $this->samples->forget($oldTemplate->image_ref);
            }
        }

        // BƯỚC 1 — hệ thống tự đánh giá chất lượng & quyết định trạng thái duyệt.
        //   - Chế độ "tự động duyệt"  → dùng điểm danh được ngay.
        //   - Chế độ "duyệt 2 bước"    → chờ giảng viên xác minh.
        $approval = $this->approvals->evaluateAuto($organization, $member, $template);

        $member->forceFill([
            'face_status' => $approval['auto_approved'] ? 'enrolled' : 'pending',
            'face_enrolled_at' => now(),
        ])->save();

        $this->countEnrollment($organization);

        $this->logAccess($organization, $member, 'enroll', 'success', [
            'template_id' => $template->getKey(),
            'samples' => count($embeddings),
            'approval_status' => $approval['status'],
        ]);

        // Thông báo cho sinh viên: đăng ký thành công nhưng còn chờ duyệt.
        // (Chế độ tự động duyệt thì không cần chờ — sinh viên dùng được ngay.)
        if (! $approval['auto_approved']) {
            $this->notifyPending($organization, $member, $template);
        }

        // Tự động dùng ảnh chụp khuôn mặt làm ảnh đại diện (nếu tổ chức
        // đang bật cờ `avatar_auto_from_face`). Ảnh được lưu ở disk riêng,
        // tách khỏi `face_templates` — và có thể xoá bất cứ lúc nào.
        if ($samples !== []) {
            try {
                $this->avatars->fromFaceCapture($organization, $member, (string) $samples[0]);
            } catch (\Throwable $e) {
                // Lỗi lưu avatar KHÔNG được làm hỏng quy trình đăng ký.
                Log::warning('Không lưu được ảnh đại diện từ ảnh chụp khuôn mặt.', [
                    'member_id' => $member->getKey(),
                    'error' => $e->getMessage(),
                ]);
            }
        }

        return [
            'ok' => true,
            'message' => $approval['message'],
            'code' => 'OK',
            'template' => $template->fresh(),
            'enrollment' => $enrollment->fresh(),
            'approval_status' => $approval['status'],
            'auto_approved' => $approval['auto_approved'],
        ];
    }

    /**
     * Thông báo cho sinh viên biết đăng ký đã xong nhưng còn chờ duyệt.
     *
     * Lỗi gửi thông báo KHÔNG được làm hỏng quy trình đăng ký — vì vậy toàn
     * bộ khối này bọc try/catch.
    */
    protected function notifyPending(Organization $organization, OrganizationMember $member, FaceTemplate $template): void
    {
        $userId = $member->user_id;

        if ($userId === null) {
            return;
        }

        try {
            FaceEnrollmentNotification::sendPending($template, (int) $userId);
        } catch (\Throwable $e) {
            Log::warning('Không gửi được thông báo chờ duyệt khuôn mặt.', [
                'member_id' => $member->getKey(),
                'error' => $e->getMessage(),
            ]);
        }
    }

    /**
     * Gọi endpoint liveness của AI service (tách riêng khỏi /enroll).
     *
     * @param  array<int, mixed>  $frames  Chuỗi frame liveness.
     * @param  string  $scope  "enroll" | "checkin" — tách khoá cache replay.
     * @param  array<int, mixed>  $directionFrames  Ảnh của thử thách quay hướng.
     * @param  array<int, string>  $directions  Chuỗi hướng server đã cấp.
    */
    protected function evaluateLiveness(Organization $organization, OrganizationMember $member, array $frames, string $scope = 'enroll', ?string $nonce = null, array $directionFrames = [], array $directions = []): bool
    {
        try {
            $payload = [
                'organization_id' => $organization->getKey(),
                'member_id' => $member->getKey(),
                'scope' => $scope,
                'frames' => AiServiceClient::normalizeFrames($frames),
                'liveness_nonce' => $nonce,
            ];

            // Lớp quay hướng: chỉ gửi khi có cả chuỗi hướng VÀ ảnh quay hướng.
            if ($directions !== [] && $directionFrames !== []) {
                $payload['directions'] = array_values($directions);
                $payload['direction_frames'] = AiServiceClient::normalizeDirectionFrames($directionFrames);
            }

            $response = $this->ai->liveness($payload);
        } catch (AiServiceException $e) {
            Log::warning('Kiểm tra liveness khi đăng ký không đạt.', [
                'member_id' => $member->getKey(),
                'code' => $e->errorCode(),
            ]);

            return false;
        } catch (\Throwable $e) {
            Log::error('AI service không phản hồi khi kiểm tra liveness đăng ký.', [
                'member_id' => $member->getKey(),
                'error' => $e->getMessage(),
            ]);

            return false;
        }

        $passed = (bool) ($response['liveness_passed'] ?? false);

        // Ghi lại TOÀN BỘ chi tiết để chẩn đoán được khi người dùng thật bị
        // từ chối: `reason` (lý do chính), `timing_reason` (chi tiết lớp
        // nhịp frame) và `scores` (số đo chớm mắt / hình học / quay hướng).
        $detail = [
            'reason' => $response['reason'] ?? null,
            'timing_ok' => $response['timing_ok'] ?? null,
            'timing_reason' => $response['timing_reason'] ?? null,
            'frames_analyzed' => $response['frames_analyzed'] ?? null,
            'scores' => $response['scores'] ?? null,
        ];

        // Kết quả quay hướng (nếu có) — ghi riêng để dễ đọc log.
        $gesture = ($response['scores'] ?? [])['gesture'] ?? null;

        if (is_array($gesture)) {
            $detail['gesture'] = [
                'status' => $gesture['status'] ?? null,
                'reason' => $gesture['reason'] ?? null,
                'directions_detected' => $gesture['directions_detected'] ?? null,
                'directions_expected' => $gesture['directions_expected'] ?? null,
                'confidence' => $gesture['confidence'] ?? null,
            ];
        }

        $this->logAccess(
            $organization,
            $member,
            'enroll_liveness',
            $passed ? 'success' : 'failed',
            $detail
        );

        if (! $passed) {
            Log::warning('Kiểm tra liveness không đạt.', array_merge($detail, [
                'member_id' => $member->getKey(),
                'organization_id' => $organization->getKey(),
                'scope' => $scope,
            ]));
        }

        return $passed;
    }

    /**
     * Xoá template khuôn mặt của thành viên (quyền bị thu hồi sinh trắc học).
     *
     * Sinh viên KHÔNG được tự xoá khuôn mặt đã đăng ký (trừ khi tổ chức
     * bật cờ `face_allow_student_revoke`). Việc thu hồi do quản trị tổ chức
     * hoặc giảng viên thực hiện — xem `FaceApprovalService::revoke()`.
     *
     * Thu hồi phải là thu hồi TRỌN VẸN:
     * 1. Xoá file ảnh khuôn mặt trên disk (ảnh crop ArcFace + ảnh gốc).
     * 2. Xoá HẲN bản ghi `face_templates` khỏi DB — không chỉ ẩn đi bằng
     * cờ `is_active`, vì bản ghi ẩn vẫn hiện trong danh sách quản lý
     * và vẫn giữ embedding (dữ liệu sinh trắc học) trong DB.
     *
     * Dùng `forceDelete()` (xoá cứng) chứ không phải `delete()` (xoá mềm):
     * thu hồi sinh trắc học là yêu cầu dữ liệu phải được gỡ bỏ hẳn,
     * không được "ẩn đi" trong bảng.
    */
    public function revoke(Organization $organization, OrganizationMember $member): array
    {
        if ((int) $member->organization_id !== (int) $organization->getKey()) {
            return $this->fail('Thành viên không thuộc tổ chức này.', 'TENANT_MISMATCH');
        }

        // Lấy toàn bộ template của thành viên TRƯỚC khi xoá, để biết đường
        // dẫn file ảnh cần dọn. `withTrashed()` để không bỏ sót template
        // đã bị xoá mềm trước đó (file ảnh của chúng vẫn còn trên disk).
        $templates = FaceTemplate::withTrashed()
            ->where('member_id', $member->getKey())
            ->get();

        foreach ($templates as $template) {
            // Ảnh crop ArcFace lưu cho giảng viên xác minh.
            $this->samples->forget($template->preview_path);

            // Ảnh gốc (nếu template cũ chưa có preview_path).
            if (is_string($template->image_ref) && $template->image_ref !== '') {
                $this->samples->forget($template->image_ref);
            }
        }

        // Xoá HẲN bản ghi template (kèm embedding) thay vì chỉ đặt cờ.
        // `forceDelete()` = xoá cứng; `delete()` chỉ đánh dấu `deleted_at`
        // nên bản ghi vẫn nằm trong DB.
        FaceTemplate::withTrashed()
            ->where('member_id', $member->getKey())
            ->forceDelete();

        // Xoá cache chống replay: nếu không, lần đăng ký/điểm danh lại sẽ
        // bị coi là phát lại video phiên trước.
        $this->ai->resetReplayCache((int) $organization->getKey(), (int) $member->getKey());

        $member->forceFill([
            'face_status' => 'none',
            'face_enrolled_at' => null,
        ])->save();

        // Nếu ảnh đại diện lấy từ ảnh chụp khuôn mặt → gỡ luôn để không còn
        // ảnh sinh trắc học nào trong hệ thống.
        if ($this->avatars->isFromFace($member)) {
            $this->avatars->remove($member);
        }

        $this->logAccess($organization, $member, 'enroll_revoke', 'success');

        return ['ok' => true, 'message' => 'Đã xoá dữ liệu khuôn mặt.', 'code' => 'OK', 'template' => null, 'enrollment' => null];
    }

    /**
     * Lấy embedding đã giải mã của một template.
     *
     * @return array<int, float>
    */
    public function decryptedEmbedding(FaceTemplate $template): array
    {
        return $this->cipher->decrypt(
            (string) $template->embedding,
            $this->cipher->aadFor(
                (int) $template->organization_id,
                (int) $template->member_id,
                (int) $template->getKey()
            )
        );
    }

    /**
     * Tính ngưỡng khớp CÁ NHÂN cho một thành viên.
     *
     * Nguyên lý: dùng độ tương đồng nội bộ (giữa chính các mẫu ảnh đã đăng
     * ký) làm chỉ báo cho biết khuôn mặt này "đặc trưng" hay "dễ nhầm".
     *
     * - similarity nội bộ CAO (≥0.75) → khuôn mặt rất đặc trưng → có thể
     * đặt ngưỡng CAO, an toàn khỏi nhầm người khác.
     * - similarity nội bộ THẤP (≈0.58) → khuôn mặt dễ nhầm → phải hạ
     * ngưỡng xuống để không từ chối chính người đó.
     *
     * Ngưỡng luôn bị kẹp trong khoảng [default, max_organization_threshold]
     * để tổ chức không tự ý đặt ngưỡng vượt trần cho phép.
     *
     * @param  array<int, array<int, float>>  $embeddings  Các mẫu đã đăng ký.
    */
    protected function personalThreshold(array $embeddings): float
    {
        $default = (float) config('ai_service.default_threshold', 0.55);
        $max = (float) config('ai_service.max_organization_threshold', 0.65);

        // Ngưỡng cá nhân = độ tương đồng nội bộ trừ một khoảng đệm an toàn.
        //
        // Khoảng đệm càng lớn thì càng "chặt" (ít chấp nhận nhầm) nhưng cũng
        // dễ từ chối người thật. Chọn 0.08: đủ để một ảnh chụp ở điều kiện
        // khác (ánh sáng, góc nghiêng) không rơi khỏi ngưỡng.
        $safetyGap = (float) config('ai_service.threshold_safety_gap', 0.08);

        if (count($embeddings) < 2) {
            return round($default, 4);
        }

        $similarities = [];

        for ($i = 0; $i < count($embeddings); $i++) {
            for ($j = $i + 1; $j < count($embeddings); $j++) {
                $similarities[] = $this->cosineSimilarity($embeddings[$i], $embeddings[$j]);
            }
        }

        if ($similarities === []) {
            return round($default, 4);
        }

        // Dùng trung vị thay vì trung bình: trung vị bền hơn khi có một mẫu
        // lạc lõng (chụp lúc mặt bị che → embedding sai).
        sort($similarities);
        $median = $similarities[intdiv(count($similarities), 2)];

        $threshold = max($default, min($max, $median - $safetyGap));

        return round($threshold, 4);
    }

    /**
     * Gộp nhiều embedding thành một vector mẫu đã chuẩn hóa L2 — dùng TRUNG
     * VỊ theo từng chiều thay vì trung bình.
     *
     * VÌ SAO TRUNG VỊ?
     * ---------------
     * Trung bình bị "kéo" bởi mọi giá trị. Một mẫu lạc lõang (chụp lúc
     * mặt bị che, hoặc chụp nhầm một người khác trong khung) sẽ làm vector
     * gộp lệch về phía mẫu đó — và template sai thì điểm danh sai.
     *
     * Trung vị theo từng chiều bỏ qua ảnh hưởng của từng mẫu lạc lõang:
     * với 3 mẫu, mỗi chiều lấy giá trị trung tâm → mẫu lạc lõang bị
     * "phủ quân" bởi hai mẫu còn lại.
     *
     * @param  array<int, array<int, float>>  $embeddings
     * @return array<int, float>
    */
    protected function medianEmbedding(array $embeddings): array
    {
        if ($embeddings === []) {
            return [];
        }

        $size = count($embeddings[0]);
        $count = count($embeddings);

        // Cột mỗi chiều, rồi lấy trung vị theo chiều đó.
        $columns = [];

        for ($i = 0; $i < $size; $i++) {
            $values = [];

            foreach ($embeddings as $embedding) {
                $values[] = (float) ($embedding[$i] ?? 0.0);
            }

            sort($values);

            // Với số lẻ: phần tử giữa. Với số chẵn: trung bình 2 giữa.
            if ($count % 2 === 1) {
                $columns[$i] = $values[intdiv($count, 2)];
            } else {
                $middle = intdiv($count, 2);
                $columns[$i] = ($values[$middle - 1] + $values[$middle]) / 2;
            }
        }

        $norm = sqrt(array_sum(array_map(static fn (float $value): float => $value * $value, $columns)));

        if ($norm <= 0.0) {
            return $columns;
        }

        return array_map(static fn (float $value): float => $value / $norm, $columns);
    }

    /**
     * Kiểm tra tính nhất quán giữa các mẫu ảnh lúc đăng ký.
     *
     * Yêu cầu: similarity cosin giữa MỌI CẶP mẫu phải ≥ ngưỡng
     * (`ai_service.enroll.consistency_threshold`). Điều này bắt được:
     * - một mẫu chụp sai người,
     * - một mẫu mặt bị che (embedding lệch mạnh),
     * - ảnh in dán vào camera ở một trong các mẫu.
     *
     * @param  array<int, array<int, float>>  $embeddings
     * @return array{ok: bool, min_similarity: float, pairs: int}
    */
    protected function consistency(array $embeddings): array
    {
        $threshold = (float) config('ai_service.enroll.consistency_threshold', 0.45);
        $count = count($embeddings);

        if ($count < 2) {
            return ['ok' => false, 'min_similarity' => 0.0, 'pairs' => 0];
        }

        $minSimilarity = 1.0;
        $pairs = 0;

        for ($i = 0; $i < $count; $i++) {
            for ($j = $i + 1; $j < $count; $j++) {
                $similarity = $this->cosineSimilarity($embeddings[$i], $embeddings[$j]);
                $pairs++;

                if ($similarity < $minSimilarity) {
                    $minSimilarity = $similarity;
                }
            }
        }

        return [
            'ok' => $minSimilarity >= $threshold,
            'min_similarity' => round($minSimilarity, 4),
            'pairs' => $pairs,
        ];
    }

    /**
     * Cosine similarity của hai vector embedding.
     *
     * @param  array<int, float>  $a
     * @param  array<int, float>  $b
    */
    protected function cosineSimilarity(array $a, array $b): float
    {
        if (count($a) !== count($b) || $a === []) {
            return 0.0;
        }

        $dot = 0.0;
        $normA = 0.0;
        $normB = 0.0;

        for ($i = 0, $count = count($a); $i < $count; $i++) {
            $dot += ($a[$i] ?? 0.0) * ($b[$i] ?? 0.0);
            $normA += ($a[$i] ?? 0.0) ** 2;
            $normB += ($b[$i] ?? 0.0) ** 2;
        }

        if ($normA <= 0.0 || $normB <= 0.0) {
            return 0.0;
        }

        return $dot / sqrt($normA * $normB);
    }

    /**
     * Tổ chức còn trong hạn mức đăng ký khuôn mặt của tháng này không?
     *
     * `max_face_enrollments_per_month = null` nghĩa là không giới hạn.
     * Tổ chức chưa có gói dịch vụ thì không chặn (luồng dùng thử).
     */
    protected function withinEnrollmentQuota(Organization $organization): bool
    {
        return ! $this->quotas->exceedsLimit($organization, 'face_enrollments');
    }

    /**
     * Tổ chức còn đủ dung lượng lưu trữ để đăng ký khuôn mặt không?
     */
    protected function withinStorageQuota(Organization $organization): bool
    {
        return ! $this->storage->exceedsLimit($organization);
    }

    /**
     * Ghi nhận 1 lượt đăng ký khuôn mặt vào bộ đếm hạn mức của tháng.
     *
     * Chỉ tính khi đăng ký THÀNH CÔNG — lượt thất bại không tiêu hạn mức
     * của tổ chức (người dùng có thể thử lại sau khi ảnh chưa đạt chất lượng).
     */
    protected function countEnrollment(Organization $organization): void
    {
        try {
            $this->quotas->increment($organization, 'face_enrollments');
        } catch (\Throwable $e) {
            Log::warning('Không ghi nhận được lượt đăng ký khuôn mặt.', [
                'organization_id' => $organization->getKey(),
                'error' => $e->getMessage(),
            ]);
        }
    }

    public function logAccess(Organization $organization, OrganizationMember $member, string $action, string $result, array $metadata = []): void
    {
        DB::table('biometric_access_logs')->insert([
            'organization_id' => $organization->getKey(),
            'member_id' => $member->getKey(),
            'actor_type' => 'member',
            'actor_id' => $member->getKey(),
            'action' => $action,
            'result' => $result,
            'metadata_json' => $metadata === [] ? null : json_encode($metadata, JSON_UNESCAPED_UNICODE),
            'created_at' => now(),
        ]);
    }

    /**
     * @return array{ok: bool, message: string, code: string, template: null, enrollment: null}
    */
    protected function fail(string $message, string $code): array
    {
        return [
            'ok' => false,
            'message' => $message,
            'code' => $code,
            'template' => null,
            'enrollment' => null,
        ];
    }
}

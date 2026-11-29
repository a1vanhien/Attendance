<?php

namespace App\Services\Biometric;

use App\Models\FaceEnrollment;
use App\Models\FaceTemplate;
use App\Models\Organization;
use App\Models\OrganizationMember;
use App\Services\Ai\AiServiceClient;
use App\Services\Ai\AiServiceException;
use App\Services\Ai\AiServiceUnavailableException;
use App\Services\Organization\AvatarService;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;

/**
 * Quy trình đăng ký khuôn mặt (Giai đoạn 4 — hạng mục 4.6).
 *
 * Luồng:
 *  1. Thành viên chụp N mẫu ảnh (tối thiểu `min_samples`).
 *  2. Mỗi mẫu được gửi lên AI service để trích xuất embedding.
 *  3. Các embedding hợp lệ được **trung bình** thành một vector mẫu
 *     (đơn giản hơn, hiệu quả hơn khi lưu nhiều template).
 *  4. Vector mẫu được mã hóa AES-256-GCM rồi lưu vào `face_templates`.
 *
 * Nguyên tắc:
 *  - Không bao giờ lưu ảnh gốc trong DB; chỉ lưu hash để tra cứu vụ việc.
 *  - Mọi lần thử đều ghi vào `face_enrollments` + `biometric_access_logs`.
 *  - Thành viên phải thuộc đúng tổ chức (cô lập tenant).
 */
class FaceEnrollmentService
{
    public function __construct(
        protected AiServiceClient $ai,
        protected EmbeddingCipher $cipher,
        protected AvatarService $avatars,
    ) {}

    /**
     * Đăng ký khuôn mặt cho một thành viên.
     *
     * @param  array<int, string>  $samples  Danh sách ảnh base64.
     * @param  array<int, string>  $livenessFrames  Chuỗi frame liveness (tuỳ chọn).
     * @return array{ok: bool, message: string, code: string, template: ?FaceTemplate, enrollment: ?FaceEnrollment}
     */
    public function enroll(Organization $organization, OrganizationMember $member, array $samples, array $livenessFrames = []): array
    {
        // Lớp cách ly tenant: thành viên phải thuộc tổ chức đang xử lý.
        if ((int) $member->organization_id !== (int) $organization->getKey()) {
            return $this->fail('Thành viên không thuộc tổ chức này.', 'TENANT_MISMATCH');
        }

        $minSamples = (int) config('ai_service.enroll.min_samples', 3);
        $maxSamples = (int) config('ai_service.enroll.max_samples', 5);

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

        // Liveness được gọi RIÊNG (endpoint /liveness) thay vì nhúng vào
        // payload /enroll. Lý do:
        //  1. Payload /enroll sẽ rất nặng (20 frame base64 ≈ 1MB) → dễ timeout.
        //  2. Băm chống-replay: gửi cùng một chuỗi frame cho nhiều mẫu sẽ khiến
        //     các lần sau bị đánh dấu REPLAY_DETECTED oan.
        //  3. Khi liveness fail, việc trích xuất embedding vẫn phải tiếp tục
        //     được để người dùng không phải chụp lại toàn bộ.
        if ($livenessFrames !== []) {
            $livenessPassed = $this->evaluateLiveness($organization, $member, $livenessFrames);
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
                    'Dịch vụ nhận diện khuôn mặt đang không khả dụng. '
                    .'Đây là sự cố hệ thống, không phải do bạn — vui lòng báo cho quản trị viên '
                    .'và thử lại sau ít phút.',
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
                    'Dịch vụ nhận diện khuôn mặt đang không khả dụng. '
                    .'Đây là sự cố hệ thống, không phải do bạn — vui lòng báo cho quản trị viên '
                    .'và thử lại sau ít phút.',
                    'AI_UNAVAILABLE'
                );
            }

            $embedding = $response['embedding'] ?? null;

            if (! is_array($embedding) || $embedding === []) {
                continue;
            }

            $embeddings[] = array_map(static fn ($value): float => (float) $value, $embedding);
            $qualityScores[] = (float) ($response['quality_score'] ?? 0);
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

        $averaged = $this->averageEmbedding($embeddings);

        $template = DB::transaction(function () use ($organization, $member, $averaged, $qualityScores, $livenessPassed, $enrollment): FaceTemplate {
            // Chỉ giữ một template hoạt động cho mỗi thành viên.
            FaceTemplate::query()
                ->where('member_id', $member->getKey())
                ->where('is_active', true)
                ->update(['is_active' => false]);

            $template = new FaceTemplate([
                'organization_id' => $organization->getKey(),
                'member_id' => $member->getKey(),
                'model_name' => config('ai_service.model_name'),
                'embedding_size' => count($averaged),
                'quality_score' => round(array_sum($qualityScores) / max(count($qualityScores), 1), 4),
                'liveness_passed' => $livenessPassed,
                'version' => 1,
                'is_active' => true,
            ]);

            $template->save();

            // Mã hoá embedding với AAD gắn với chính template này.
            $template->forceFill([
                'embedding' => $this->cipher->encrypt(
                    $averaged,
                    $this->cipher->aadFor((int) $organization->getKey(), (int) $member->getKey(), (int) $template->getKey())
                ),
            ])->save();

            $enrollment->forceFill([
                'status' => 'success',
                'face_template_id' => $template->getKey(),
                'quality_score' => $template->quality_score,
                'liveness_passed' => $livenessPassed,
            ])->save();

            return $template;
        });

        $member->forceFill([
            'face_status' => 'enrolled',
            'face_enrolled_at' => now(),
        ])->save();

        $this->logAccess($organization, $member, 'enroll', 'success', [
            'template_id' => $template->getKey(),
            'samples' => count($embeddings),
        ]);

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
            'message' => 'Đăng ký khuôn mặt thành công.',
            'code' => 'OK',
            'template' => $template,
            'enrollment' => $enrollment->fresh(),
        ];
    }

    /**
     * Gọi endpoint liveness của AI service (tách riêng khỏi /enroll).
     *
     * @param  array<int, string>  $frames
     * @param  string  $scope  "enroll" | "checkin" — tách khoá cache replay.
     */
    protected function evaluateLiveness(Organization $organization, OrganizationMember $member, array $frames, string $scope = 'enroll'): bool
    {
        try {
            $response = $this->ai->liveness([
                'organization_id' => $organization->getKey(),
                'member_id' => $member->getKey(),
                'scope' => $scope,
                'frames' => $frames,
            ]);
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

        $this->logAccess($organization, $member, 'enroll_liveness', $passed ? 'success' : 'failed', [
            'reason' => $response['reason'] ?? null,
        ]);

        return $passed;
    }

    /**
     * Xoá template khuôn mặt của thành viên (quyền bị thu hồi sinh trắc học).
     */
    public function revoke(Organization $organization, OrganizationMember $member): array
    {
        if ((int) $member->organization_id !== (int) $organization->getKey()) {
            return $this->fail('Thành viên không thuộc tổ chức này.', 'TENANT_MISMATCH');
        }

        FaceTemplate::query()
            ->where('member_id', $member->getKey())
            ->update(['is_active' => false]);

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
     * Trung bình nhiều embedding thành một vector mẫu đã chuẩn hóa L2.
     *
     * @param  array<int, array<int, float>>  $embeddings
     * @return array<int, float>
     */
    protected function averageEmbedding(array $embeddings): array
    {
        $size = count($embeddings[0]);
        $sum = array_fill(0, $size, 0.0);

        foreach ($embeddings as $embedding) {
            for ($i = 0; $i < $size; $i++) {
                $sum[$i] += $embedding[$i] ?? 0.0;
            }
        }

        $averaged = array_map(static fn (float $value): float => $value / count($embeddings), $sum);

        $norm = sqrt(array_sum(array_map(static fn (float $value): float => $value * $value, $averaged)));

        if ($norm <= 0.0) {
            return $averaged;
        }

        return array_map(static fn (float $value): float => $value / $norm, $averaged);
    }

    /**
     * Ghi nhật ký truy cập sinh trắc học.
     *
     * @param  array<string, mixed>  $metadata
     */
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

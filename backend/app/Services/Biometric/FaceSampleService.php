<?php

namespace App\Services\Biometric;

use App\Models\Organization;
use App\Models\OrganizationMember;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Storage;

/**
 * Lưu ảnh khuôn mặt đã CẮT CHUẨN để giảng viên xác minh.
 *
 * Vì sao cần ảnh riêng?
 * --------------------
 * Ảnh chụp thô từ camera là **toàn khung hình**: khuôn mặt chỉ chiếm một
 * phần nhỏ, xung quanh là nền, tay, vật cản. Giảng viên nhìn ảnh đó rất
 * khó xác định đây có đúng là khuôn mặt sinh viên hay không.
 *
 * AI service đã cắt ảnh theo chuẩn ArcFace (`norm_crop`) — đúng ảnh dùng để
 * sinh embedding — nên ta lưu ảnh đó. Giảng viên nhìn thấy đúng khuôn mặt
 * mà hệ thống đã ghi nhận.
 *
 * Ảnh được lưu trên disk `local` (private) và chỉ truy cập được qua route
 * có kiểm tra quyền — không public ra internet.
 */
class FaceSampleService
{
    /**
     * Thư mục gốc trên disk `local`.
     */
    protected const ROOT = 'face-samples';

    /**
     * Lưu ảnh khuôn mặt đã cắt cho một thành viên.
     *
     * @param  string  $base64  Ảnh JPEG base64 (không kèm data URI).
     * @return string|null  Đường dẫn tương đối trên disk, hoặc null nếu lỗi.
     *
     * @throws \App\Exceptions\QuotaExceededException khi vượt hạn mức dung
     *         lượng lưu trữ của gói dịch vụ.
     */
    public function store(Organization $organization, OrganizationMember $member, string $base64): ?string
    {
        $binary = $this->decode($base64);

        if ($binary === null) {
            return null;
        }

        // Chặn vượt hạn mức dung lượng lưu trữ TRƯỚC khi ghi tệp.
        app(\App\Services\Subscription\StorageQuotaService::class)
            ->assertCanStore($organization, strlen($binary));

        $relative = $this->relativePath($organization, $member);

        Storage::disk('local')->put($relative, $binary);

        return $relative;
    }

    /**
     * Xoá ảnh khuôn mặt đã lưu (dùng khi thu hồi sinh trắc học).
     *
     * Chỉ xoá file nằm trong các thư mục do hệ thống quản lý
     * (`face-samples/`, `biometrics/`) để không vô tình xoá nhầm file
     * khác nếu `preview_path` / `image_ref` bị nhập sai.
     */
    public function forget(?string $relative): void
    {
        if (! is_string($relative) || $relative === '') {
            return;
        }

        // Chặn path traversal (`../../`) và chỉ chấp nhận path trong
        // thư mục ảnh sinh trắc học.
        if (
            str_contains($relative, '..')
            || ! (
                str_starts_with($relative, self::ROOT.'/')
                || str_starts_with($relative, 'biometrics/')
            )
        ) {
            return;
        }

        try {
            if (Storage::disk('local')->exists($relative)) {
                Storage::disk('local')->delete($relative);
            }
        } catch (\Throwable $e) {
            Log::warning('Không xoá được ảnh khuôn mặt đã lưu.', [
                'path' => $relative,
                'error' => $e->getMessage(),
            ]);
        }
    }

    /**
     * Đường dẫn tương đối trên disk.
     */
    protected function relativePath(Organization $organization, OrganizationMember $member): string
    {
        return self::ROOT.'/'.$organization->getKey().'/'.$member->getKey().'.jpg';
    }

    /**
     * Giải mã base64 thành binary, loại bỏ data URI nếu có.
     */
    protected function decode(string $base64): ?string
    {
        $base64 = trim($base64);

        if ($base64 === '') {
            return null;
        }

        if (str_starts_with($base64, 'data:')) {
            $base64 = (string) substr($base64, (int) strpos($base64, ',') + 1);
        }

        $binary = base64_decode($base64, true);

        if ($binary === false || $binary === '') {
            return null;
        }

        return $binary;
    }
}

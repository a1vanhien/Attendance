<?php

namespace App\Services\Subscription;

use App\Exceptions\QuotaExceededException;
use App\Models\Organization;
use App\Models\Subscription;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;

/**
 * Hạn mức dung lượng lưu trữ của tổ chức (theo gói dịch vụ).
 *
 * Hạng mục 3.1 của kế hoạch "Tích hợp thanh toán online & quản lý gói":
 * mỗi gói dịch vụ có thể giới hạn dung lượng lưu trữ bằng
 * `plans.max_storage_mb`.
 *
 * Cách đo:
 * - Các tệp đã ghi nhận trong DB (biên nhận hóa đơn, bằng chứng điều
 *   chỉnh) có sẵn `size_bytes` → cộng trực tiếp, không cần quét đĩa.
 * - Các thư mục trên disk mà không có bảng theo dõi (ảnh khuôn mặt, ảnh
 *   đại diện) → quét kích thước thư mục theo tổ chức.
 */
class StorageQuotaService
{
    /**
     * Các thư mục trên disk theo tổ chức, định dạng: `mẫu đường dẫn`.
     *
     * - `face-samples/{orgId}/` : ảnh khuôn mặt đã cắt chuẩn ArcFace.
     * - `avatars/{orgId}/`      : ảnh đại diện của thành viên.
     */
    protected const DISK_DIRECTORIES = [
        'face-samples/%d/',
        'avatars/%d/',
    ];

    /**
     * Tổng dung lượng (bytes) mà tổ chức đang dùng.
     */
    public function usedBytes(Organization $organization): int
    {
        $orgId = (int) $organization->getKey();

        $fromDatabase = (int) DB::table('invoice_evidence')
            ->join('invoices', 'invoices.id', '=', 'invoice_evidence.invoice_id')
            ->where('invoices.organization_id', $orgId)
            ->sum('invoice_evidence.size_bytes');

        $fromDatabase += (int) DB::table('adjustment_attachments')
            ->where('organization_id', $orgId)
            ->sum('size_bytes');

        return $fromDatabase + $this->diskBytes($orgId);
    }

    /**
     * Dung lượng (bytes) trên các thư mục được quản lý của tổ chức.
     */
    protected function diskBytes(int $orgId): int
    {
        $total = 0;

        foreach (self::DISK_DIRECTORIES as $pattern) {
            $directory = sprintf($pattern, $orgId);

            try {
                if (! Storage::disk('local')->exists($directory)) {
                    continue;
                }

                foreach (Storage::disk('local')->files($directory) as $file) {
                    $total += (int) Storage::disk('local')->size($file);
                }
            } catch (\Throwable $e) {
                // Quét lỗi thì bỏ qua — dung lượng sẽ được đo lại ở lần sau.
                continue;
            }
        }

        return $total;
    }

    /**
     * Hạn mức dung lượng (bytes) theo gói hiện tại. Null = không giới hạn.
     *
     * Tính cả hạn mức vượt mà tổ chức đã mua thêm (dung lượng tính theo MB).
     */
    public function limitBytes(Organization $organization): ?int
    {
        $plan = $organization->subscriptions()
            ->where('status', Subscription::STATUS_ACTIVE)
            ->whereDate('ends_at', '>=', now()->toDateString())
            ->orderByDesc('ends_at')
            ->first()
            ?->plan;

        $mb = $plan?->max_storage_mb;

        // Hạn mức vượt đã mua thêm (đơn vị MB).
        $extraMb = app(QuotaService::class)->overrideTotal($organization, 'storage');

        if ($mb === null) {
            return $extraMb > 0 ? $extraMb * 1024 * 1024 : null;
        }

        return (((int) $mb + $extraMb) * 1024 * 1024);
    }

    /**
     * Tổ chức đã vượt hạn mức dung lượng chưa?
     */
    public function exceedsLimit(Organization $organization): bool
    {
        $limit = $this->limitBytes($organization);

        if ($limit === null || $limit <= 0) {
            return false;
        }

        return $this->usedBytes($organization) >= $limit;
    }

    /**
     * Kiểm tra dung lượng trước khi lưu thêm một tệp.
     *
     * @throws QuotaExceededException
     */
    public function assertCanStore(Organization $organization, int $additionalBytes = 0): void
    {
        $limit = $this->limitBytes($organization);

        if ($limit === null || $limit <= 0) {
            return;
        }

        $used = $this->usedBytes($organization);

        if ($used + max(0, $additionalBytes) > $limit) {
            throw new QuotaExceededException(
                'Đã vượt hạn mức dung lượng lưu trữ của gói dịch vụ. '
                .'Vui lòng liên hệ quản trị viên nền tảng để nâng cấp gói.',
                [
                    'resource' => 'storage',
                    'used' => $used,
                    'limit' => $limit,
                ]
            );
        }
    }
}

<?php

namespace App\Jobs;

use App\Models\FaceTemplate;
use App\Models\Subscription;
use App\Services\Maintenance\LogPartitioner;
use App\Services\Subscription\InvoiceService;
use App\Services\Subscription\SubscriptionLifecycleService;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Storage;

/**
 * Job bảo trì định kỳ (GĐ8 — hạng mục 8.9).
 *
 * Sáu nhiệm vụ:
 *  1. Dọn ảnh tham chiếu sinh trắc học cũ (theo chính sách lưu giữ).
 *  2. Dọn lượt đăng ký khuôn mặt mồ côi.
 *  3. Cắt log cũ & log đăng nhập.
 *  4. Tách bảng log theo tháng (`LogPartitioner`).
 *  5. Đánh dấu hóa đơn quá hạn & quét thuê bao.
 *  6. Đối soát bộ đếm quota (đọc DB làm chuẩn, ghi đè bộ đếm nóng Redis).
 *
 * Job chạy hàng ngày lúc 03:00 theo `routes/console.php`.
 */
class RunMaintenanceJob implements ShouldQueue
{
    use Dispatchable;
    use InteractsWithQueue;
    use Queueable;
    use SerializesModels;

    public int $timeout = 900;

    public int $tries = 2;

    /**
     * Số ngày giữ lại ảnh tham chiếu sinh trắc học.
     */
    public const BIOMETRIC_IMAGE_RETENTION_DAYS = 30;

    /**
     * Số ngày giữ lại log hoạt động.
     */
    public const ACTIVITY_LOG_RETENTION_DAYS = 365;

    /**
     * Số ngày giữ lại log đăng nhập.
     */
    public const LOGIN_ATTEMPT_RETENTION_DAYS = 180;

    /**
     * @return array<string, mixed>
     */
    public function handle(
        SubscriptionLifecycleService $lifecycle,
        InvoiceService $invoices,
        LogPartitioner $partitioner,
    ): array {
        $stats = [];

        $stats['biometric_images'] = $this->purgeBiometricImages();
        $stats['face_enrollments'] = $this->purgeOrphanEnrollments();
        $stats['login_attempts'] = $this->purgeLoginAttempts();
        $stats['activity_logs'] = $this->purgeActivityLogs();
        $stats['expired_invoices'] = $invoices->markOverdue();
        $stats['subscriptions'] = $lifecycle->processAll();
        $stats['quota_counters'] = $this->reconcileQuotaCounters();
        $stats['log_partitions'] = $partitioner->partition();

        Log::info('Hoàn tất job bảo trì định kỳ.', $stats);

        return $stats;
    }

    /**
     * Xoá ảnh tham chiếu cũ của khuôn mặt & vô hiệu template không còn ảnh.
     */
    protected function purgeBiometricImages(): int
    {
        $cutoff = now()->subDays(self::BIOMETRIC_IMAGE_RETENTION_DAYS);

        $templates = FaceTemplate::query()
            ->withoutGlobalScopes()
            ->whereNotNull('image_ref')
            ->where('created_at', '<', $cutoff)
            ->limit(500)
            ->get();

        $removed = 0;

        foreach ($templates as $template) {
            $path = (string) $template->image_ref;

            // Chỉ xoá file nằm trong thư mục ảnh sinh trắc học của hệ thống.
            if (str_starts_with($path, 'biometrics/') && Storage::disk('local')->exists($path)) {
                Storage::disk('local')->delete($path);
            }

            $template->forceFill(['image_ref' => null])->save();
            $removed++;
        }

        return $removed;
    }

    /**
     * Dọn lượt đăng ký khuôn mặt bị mồ côi (template đã bị xoá).
     */
    protected function purgeOrphanEnrollments(): int
    {
        return DB::table('face_enrollments')
            ->where('status', '!=', 'success')
            ->where('created_at', '<', now()->subDays(self::BIOMETRIC_IMAGE_RETENTION_DAYS))
            ->where(function ($query): void {
                $query->whereNull('face_template_id')
                    ->orWhereNotIn('face_template_id', DB::table('face_templates')->select('id'));
            })
            ->delete();
    }

    /**
     * Cắt log đăng nhập cũ.
     */
    protected function purgeLoginAttempts(): int
    {
        return DB::table('user_login_attempts')
            ->where('created_at', '<', now()->subDays(self::LOGIN_ATTEMPT_RETENTION_DAYS))
            ->delete();
    }

    /**
     * Cắt log hoạt động cũ.
     */
    protected function purgeActivityLogs(): int
    {
        return DB::table('activity_logs')
            ->where('created_at', '<', now()->subDays(self::ACTIVITY_LOG_RETENTION_DAYS))
            ->delete();
    }

    /**
     * Đối soát bộ đếm quota: đồng bộ giá trị nóng trong Redis với DB.
     *
     * Ngoài việc đồng bộ Redis, bộ đếm `members_count` được **tính lại từ
     * bảng `organization_members`** — đây là số liệu chuẩn (nguồn sự thật).
     * Nhờ vậy hạn mức thành viên luôn chính xác kể cả khi có import/xoá
     * hàng loạt ngoài luồng nghiệp vụ chuẩn.
     */
    protected function reconcileQuotaCounters(): int
    {
        $reconciled = 0;

        Subscription::query()
            ->acrossOrganizations()
            ->where('status', Subscription::STATUS_ACTIVE)
            ->each(function (Subscription $subscription) use (&$reconciled): void {
                $organization = $subscription->organization;

                if ($organization === null) {
                    return;
                }

                $usage = DB::table('subscription_usages')
                    ->where('subscription_id', $subscription->getKey())
                    ->where('period_year', now()->year)
                    ->where('period_month', now()->month)
                    ->first();

                if ($usage === null) {
                    return;
                }

                // Số liệu chuẩn: đếm trực tiếp từ bảng thành viên.
                $memberCount = DB::table('organization_members')
                    ->where('organization_id', $organization->getKey())
                    ->whereNull('deleted_at')
                    ->count();

                DB::table('subscription_usages')
                    ->where('id', $usage->id)
                    ->update(['members_count' => $memberCount]);

                $usage->members_count = $memberCount;

                foreach (['members', 'sessions', 'attempts', 'ai_recognitions'] as $resource) {
                    $column = match ($resource) {
                        'members' => 'members_count',
                        'sessions' => 'sessions_count',
                        'attempts' => 'attempts_count',
                        'ai_recognitions' => 'ai_recognitions_count',
                    };

                    AggregateQuotaCounters::set($organization, $resource, (int) $usage->{$column});
                    $reconciled++;
                }
            });

        return $reconciled;
    }
}

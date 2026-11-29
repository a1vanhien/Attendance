<?php

namespace App\Console\Commands;

use App\Services\Rbac\PermissionSyncService;
use Illuminate\Console\Command;

/**
 * Đồng bộ catalog permission + ma trận quyền của mọi tổ chức.
 *
 * Chạy sau khi thêm/sửa quyền trong `PermissionCatalog`:
 *
 *     php artisan rbac:sync
 *
 * Lệnh idempotent — chạy lại nhiều lần vẫn cho kết quả như nhau.
 */
class SyncRbacCommand extends Command
{
    protected $signature = 'rbac:sync {--roles-only : Bỏ qua bước đồng bộ bảng permissions}';

    protected $description = 'Đồng bộ catalog permission và gán lại ma trận quyền cho mọi tổ chức.';

    public function handle(): int
    {
        $service = app(PermissionSyncService::class);

        if ($this->option('roles-only')) {
            $count = app(\App\Services\Rbac\OrganizationRoleService::class)->resyncAll();

            $this->info('Đã đồng bộ quyền cho '.$count.' tổ chức.');

            return self::SUCCESS;
        }

        $result = $service->syncAndResync();

        $this->info(sprintf(
            'Permission: %d mới, %d cập nhật (tổng %d).',
            $result['created'],
            $result['updated'],
            $result['total'],
        ));

        $this->info('Đã đồng bộ lại ma trận quyền cho toàn bộ tổ chức.');

        return self::SUCCESS;
    }
}

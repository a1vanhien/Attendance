<?php

namespace App\Services\Rbac;

use App\Models\Permission;
use App\Support\PermissionCatalog;
use Illuminate\Support\Facades\DB;

/**
 * Đồng bộ catalog permission (code) với bảng `permissions` trong DB.
 *
 * Vì sao cần:
 * - Catalog permission nằm trong code (`PermissionCatalog::PERMISSIONS`) nhưng
 *   được gán cho role qua bảng `role_permission` — nếu DB thiếu một dòng
 *   permission thì mọi role sẽ "âm thầm" mất quyền đó: menu bị ẩn, route
 *   trả 403 dù code đã cấu hình đúng.
 * - Khi thêm permission mới vào catalog, chạy `php artisan db:seed` trên môi
 *   trường production là không khả thi. Vì vậy catalog phải tự đồng bộ.
 */
class PermissionSyncService
{
    /**
     * Đảm bảo mọi permission trong catalog tồn tại trong DB.
     *
     * @return array{created: int, updated: int, total: int}
     */
    public function sync(): array
    {
        $created = 0;
        $updated = 0;

        DB::transaction(function () use (&$created, &$updated): void {
            $existing = Permission::query()
                ->pluck('id', 'name')
                ->all();

            foreach (PermissionCatalog::PERMISSIONS as $name => $meta) {
                if (! isset($existing[$name])) {
                    Permission::query()->create([
                        'name' => $name,
                        'module' => $meta['module'],
                        'description' => $meta['description'],
                    ]);

                    $created++;

                    continue;
                }

                // Cập nhật module/mô tả nếu code đã đổi.
                $permission = Permission::query()->find($existing[$name]);

                if ($permission === null) {
                    continue;
                }

                if ($permission->module !== $meta['module']
                    || $permission->description !== $meta['description']) {
                    $permission->update([
                        'module' => $meta['module'],
                        'description' => $meta['description'],
                    ]);

                    $updated++;
                }
            }
        });

        return [
            'created' => $created,
            'updated' => $updated,
            'total' => count(PermissionCatalog::PERMISSIONS),
        ];
    }

    /**
     * Đồng bộ permission VÀ gán lại ma trận quyền cho mọi tổ chức.
     *
     * Dùng khi catalog thay đổi: permission mới phải được gán cho các role
     * hệ thống của các tổ chức đang tồn tại (kể cả tổ chức `pending` — vì
     * chủ tổ chức vừa đăng ký đã có thể đăng nhập ngay).
     */
    public function syncAndResync(): array
    {
        $result = $this->sync();

        app(OrganizationRoleService::class)->resyncAll();

        return $result;
    }
}

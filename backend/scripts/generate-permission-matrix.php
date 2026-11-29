<?php

/**
 * Sinh bảng ma trận quyền (markdown) từ `PermissionCatalog`.
 *
 * Dùng để cập nhật `docs/authorization.md` khi catalog thay đổi — tránh
 * viết tay lệch với code.
 *
 * Chạy: php scripts/generate-permission-matrix.php
 */

require __DIR__.'/../vendor/autoload.php';

use App\Support\PermissionCatalog;

$app = require_once __DIR__.'/../bootstrap/app.php';
$app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();

$roles = ['org-owner', 'org-admin', 'dept-head', 'instructor', 'student'];

// Quyền "giới hạn phạm vi dữ liệu" — hiển thị ○ thay vì ●.
$limited = [
    'org-owner' => [],
    'org-admin' => [],
    'dept-head' => ['organization.members.manage'],
    'instructor' => ['reports.view.department'],
    'student' => [],
];

$matrix = [];

foreach (array_keys(PermissionCatalog::PERMISSIONS) as $permission) {
    // Permission nền tảng không thuộc tổ chức — không hiện trong ma trận.
    if (str_starts_with($permission, 'platform.')) {
        continue;
    }

    $row = [$permission];

    foreach ($roles as $slug) {
        $names = PermissionCatalog::expand(PermissionCatalog::ORGANIZATION_ROLES[$slug]['permissions']);

        if (! in_array($permission, $names, true)) {
            $row[] = '❌';

            continue;
        }

        $row[] = in_array($permission, $limited[$slug] ?? [], true) ? '○' : '●';
    }

    $matrix[] = $row;
}

$header = ['Permission', '`org-owner`', '`org-admin`', '`dept-head`', '`instructor`', '`student`'];
$divider = ['---', '---', '---', '---', '---', '---'];

$lines = [];
$lines[] = '| ' . implode(' | ', $header) . ' |';
$lines[] = '| ' . implode(' | ', $divider) . ' |';

foreach ($matrix as $row) {
    $lines[] = '| ' . implode(' | ', $row) . ' |';
}

echo implode("\n", $lines), "\n";

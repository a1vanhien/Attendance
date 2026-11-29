<?php

$path = __DIR__.'/../database/seeders/DemoDataSeeder.php';
$content = file_get_contents($path);

// Loại bỏ BOM (UTF-8 with BOM) nếu có — BOM trước `<?php` làm PHP báo lỗi
// "Namespace declaration statement has to be the very first statement".
if (str_starts_with($content, "\xEF\xBB\xBF")) {
    $content = substr($content, 3);
    file_put_contents($path, $content);
    echo "BOM removed from DemoDataSeeder.php\n";
} else {
    echo "No BOM found\n";
}

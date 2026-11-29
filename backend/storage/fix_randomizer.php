<?php

$path = __DIR__.'/../database/seeders/DemoDataSeeder.php';
$content = file_get_contents($path);

$before = substr_count($content, '->int(');
$content = str_replace('->int(', '->getInt(', $content);
file_put_contents($path, $content);

echo "Replaced {$before} occurrence(s) of ->int( with ->getInt(\n";

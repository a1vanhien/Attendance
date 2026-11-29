<?php

$files = [
    'A' => 'c__Users_admin_AppData_Roaming_Cursor_User_workspaceStorage_ba3be6cdde748f4400a947cd227d7051_images_image-e774943d-9a3f-4ac9-b204-08f41e587d02.png',
    'B' => 'c__Users_admin_AppData_Roaming_Cursor_User_workspaceStorage_ba3be6cdde748f4400a947cd227d7051_images_image-f77a8a1d-f747-4840-b441-18917b5c61d3.png',
    'C' => 'c__Users_admin_AppData_Roaming_Cursor_User_workspaceStorage_ba3be6cdde748f4400a947cd227d7051_images_image-5c5ab931-131a-49b9-b281-1e2df9d3f0fc.png',
];

$dir = 'C:/Users/admin/.cursor/projects/c-xampp-htdocs-Attendance/assets/';

foreach ($files as $key => $file) {
    $src = $dir.$file;
    $img = imagecreatefrompng($src);
    $w = imagesx($img);
    $h = imagesy($img);

    echo $key.': '.$w.'x'.$h.PHP_EOL;

    // Cắt 4 vùng (trên, giữa, dưới) và phóng 2x.
    $sliceH = (int) ($h / 3);

    for ($i = 0; $i < 3; $i++) {
        $y = $i * $sliceH;
        $crop = imagecreatetruecolor($w, $sliceH);
        imagecopy($crop, $img, 0, 0, 0, $y, $w, $sliceH);
        $big = imagecreatetruecolor($w * 2, $sliceH * 2);
        imagecopyresampled($big, $crop, 0, 0, 0, 0, $w * 2, $sliceH * 2, $w, $sliceH);
        imagepng($big, $dir.'tmp_'.$key.'_'.$i.'.png');
    }

    imagedestroy($img);
}

echo 'done'.PHP_EOL;

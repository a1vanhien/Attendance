<?php

use Illuminate\Support\Facades\Crypt;

// Đo độ dài ciphertext thực tế của Crypt::encryptString cho các giá trị khác nhau.
$cases = [
    'tax_code 10' => '1234567890',
    'phone 10' => '0912345678',
    'address 50' => str_repeat('a', 50),
    'address 100' => str_repeat('b', 100),
    'address 255' => str_repeat('c', 255),
];

foreach ($cases as $label => $value) {
    $encrypted = Crypt::encryptString($value);
    printf("%-16s plaintext=%-4d ciphertext=%d (prefix enc: => %d)\n", $label, strlen($value), strlen($encrypted), strlen($encrypted) + 4);
}

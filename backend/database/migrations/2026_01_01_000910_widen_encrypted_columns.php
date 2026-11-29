<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * GĐ9 — hạng mục 9.7: mở rộng cột mã hóa để chứa ciphertext.
 *
 * BUG PHÁT HIỆN KHI CHẠY SEEDER DỮ LIỆU MẪU (GĐ9-9.1):
 *
 * `EncryptedAttribute` mã hóa bằng `Crypt::encryptString()` (AES-256-CBC +
 * HMAC-SHA256) rồi ghi kèm tiền tố `enc:`. Ciphertext luôn LỚN HƠN nhiều
 * lần so với bản rõ:
 *
 *   plaintext  10 ký tự  -> ciphertext 200 ký tự (204 kèm `enc:`)
 *   plaintext  50 ký tự  -> ciphertext 288 ký tự (292 kèm `enc:`)
 *   plaintext 255 ký tự  -> ciphertext 628 ký tự (632 kèm `enc:`)
 *
 * Trong khi schema GĐ8 khai:
 *   - `organizations.tax_code`      varchar(50)  -> tràn khi ghi 10 ký tự
 *   - `users.phone`                  varchar(30)  -> tràn khi ghi 10 ký tự
 *   - `organization_members.phone`   varchar(30)  -> tràn khi ghi 10 ký tự
 *   - `organization_members.address` varchar(255) -> tràn khi ghi >~90 ký tự
 *
 * Lỗi SQL: `Data too long for column 'tax_code'` (MySQL/MariaDB strict mode).
 *
 * Cách sửa: mở rộng đúng những cột dùng `EncryptedAttribute` để chứa được
 * ciphertext tối đa của plaintext gốc. Bản rõ cũ (chưa mã hóa) vẫn đọc
 * được vì cast chỉ giải mã khi giá trị có tiền tố `enc:`.
 *
 * Lưu ý: phải khai báo lại `nullable()` vì `change()` sẽ reset thuộc tính cột
 * về mặc định (`NOT NULL`) nếu không chỉ định.
 */
return new class extends Migration
{
    /**
     * Bảng => [cột, độ dài plaintext tối đa, độ dài cột mới].
     *
     * Chỉ liệt kê các cột THỰC SỰ dùng `EncryptedAttribute`:
     *  - Organization::$casts        → tax_code
     *  - OrganizationMember::$casts   → phone, address
     *  - User::$casts                → phone
     */
    private const COLUMNS = [
        'organizations' => [
            ['tax_code', 50, 700],
        ],
        'organization_members' => [
            ['phone', 30, 700],
            ['address', 255, 700],
        ],
        'users' => [
            ['phone', 30, 700],
        ],
    ];

    public function up(): void
    {
        foreach (self::COLUMNS as $table => $columns) {
            if (! Schema::hasTable($table)) {
                continue;
            }

            foreach ($columns as [$column, , $length]) {
                if (! Schema::hasColumn($table, $column)) {
                    continue;
                }

                Schema::table($table, function (Blueprint $blueprint) use ($column, $length): void {
                    $blueprint->string($column, $length)->nullable()->change();
                });
            }
        }
    }

    public function down(): void
    {
        // Không thu nhỏ lại: dữ liệu đã mã hóa sẽ không còn vừa cột gốc.
        // Việc thu hồi cột phải đi kèm quy trình giải mã & re-encrypt riêng.
    }
};

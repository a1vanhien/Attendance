<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Cho phép `face_templates.embedding` nullable.
 *
 * Lý do: AAD của AES-256-GCM gắn với `organization_id` + `member_id` +
 * `template_id`. Vì `template_id` chỉ có sau khi INSERT, template được tạo
 * ở trạng thái "chưa có embedding" rồi mới ghi ciphertext — cả hai thao tác
 * nằm trong cùng transaction nên template không bao giờ tồn tại ở trạng
 * thái nửa vời ngoài transaction.
 *
 * Mọi truy vấn đọc template đều lọc `embedding IS NOT NULL`.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('face_templates', function (Blueprint $table): void {
            $table->binary('embedding')->nullable()->change();
        });
    }

    public function down(): void
    {
        Schema::table('face_templates', function (Blueprint $table): void {
            $table->binary('embedding')->nullable(false)->change();
        });
    }
};

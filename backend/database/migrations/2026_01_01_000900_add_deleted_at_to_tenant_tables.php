<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Bổ sung cột `deleted_at` cho các bảng thuộc phạm vi tenant vốn được tạo
 * mà thiếu cột soft-delete, trong khi model kế thừa BaseTenantModel (dùng
 * SoftDeletes). Không có cột này, mọi truy vấn Eloquent trên các bảng đó sẽ
 * sinh lỗi SQL "no such column: <table>.deleted_at".
 */
return new class extends Migration
{
    /** @var list<string> */
    protected array $tables = [
        'organization_profiles',
        'adjustment_attachments',
        'adjustment_requests',
        'ai_inference_logs',
        'attendance_methods',
        'attendance_records',
        'attendance_record_logs',
        'face_enrollments',
        'location_checks',
        'notifications',
        'qr_tokens',
    ];

    public function up(): void
    {
        foreach ($this->tables as $table) {
            if (! Schema::hasTable($table) || Schema::hasColumn($table, 'deleted_at')) {
                continue;
            }

            Schema::table($table, function (Blueprint $blueprint): void {
                $blueprint->softDeletes();
            });
        }
    }

    public function down(): void
    {
        foreach ($this->tables as $table) {
            if (! Schema::hasTable($table) || ! Schema::hasColumn($table, 'deleted_at')) {
                continue;
            }

            Schema::table($table, function (Blueprint $blueprint): void {
                $blueprint->dropSoftDeletes();
            });
        }
    }
};

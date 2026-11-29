<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * GĐ8 — hạng mục 8.6: logo thương hiệu theo tổ chức.
 *
 * Logo được lưu trên disk `local` (private) nên bảng chỉ giữ đường dẫn tương
 * đối trong storage. Việc phục vụ file đi qua route có kiểm tra quyền.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('organization_profiles', function (Blueprint $table): void {
            $table->string('logo_path', 255)->nullable()->after('secondary_color');
        });
    }

    public function down(): void
    {
        Schema::table('organization_profiles', function (Blueprint $table): void {
            $table->dropColumn('logo_path');
        });
    }
};

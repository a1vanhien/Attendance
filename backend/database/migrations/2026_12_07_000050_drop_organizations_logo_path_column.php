<?php

use App\Support\Database\SchemaHelper;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * C-07 — Xoá `organizations.logo_path` (trùng `organization_profiles.logo_path`).
 *
 * Đã kiểm chứng: `organizations.logo_path` luôn NULL (0 dòng) →
 * không mất dữ liệu. Bảng `organization_profiles` là bảng mở rộng 1:1 nên
 * giữ `logo_path` ở đây là nguồn duy nhất.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasColumn('organizations', 'logo_path')) {
            return;
        }

        // Kiểm tra: không được có dữ liệu ở organizations.logo_path.
        $nonNull = DB::table('organizations')
            ->whereNotNull('logo_path')
            ->where('logo_path', '!=', '')
            ->count();

        if ($nonNull > 0) {
            throw new RuntimeException(
                "C-07 abort: {$nonNull} tổ chức vẫn có organizations.logo_path. "
                .'Cần chuyển sang organization_profiles.logo_path trước khi xoá.'
            );
        }

        // MySQL tự loại index khi drop cột, SQLite thì không → drop trước.
        SchemaHelper::dropIndexesForColumns('organizations', ['logo_path']);

        Schema::table('organizations', function (Blueprint $table): void {
            $table->dropColumn('logo_path');
        });
    }

    public function down(): void
    {
        if (! Schema::hasColumn('organizations', 'logo_path')) {
            Schema::table('organizations', function (Blueprint $table): void {
                $table->string('logo_path')->nullable()->after('locale');
            });
        }
    }
};

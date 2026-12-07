<?php

use App\Support\Database\SchemaHelper;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * C-05 — Xoá cột chết `attendance_records.methods`.
 *
 * Cột này lưu CSV song song với cột ENUM `attendance_records.method`.
 * Đã kiểm chứng trên dữ liệu thật: **100% dòng đều NULL** → không mất dữ liệu.
 *
 * Bước này CHỈ XOÁ sau khi M-02 đã backfill `attendance_session_methods`.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasColumn('attendance_records', 'methods')) {
            // MySQL tự loại index khi drop cột, SQLite thì không → drop trước.
            SchemaHelper::dropIndexesForColumns('attendance_records', ['methods']);

            Schema::table('attendance_records', function (Blueprint $table): void {
                $table->dropColumn('methods');
            });
        }
    }

    public function down(): void
    {
        if (! Schema::hasColumn('attendance_records', 'methods')) {
            Schema::table('attendance_records', function (Blueprint $table): void {
                $table->string('methods', 60)->nullable()->after('method');
            });
        }
    }
};

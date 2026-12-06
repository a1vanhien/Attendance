<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * XOÁ cột `departments.leader_member_id`.
 *
 * Cột này phục vụ vai trò "Trưởng đơn vị / Trưởng khoa" (`dept-head`) —
 * vai trò này đã được gộp vào "Giảng viên" (xem migration
 * `2026_12_04_000012_merge_dept_head_into_instructor`) nên chức "trưởng khoa"
 * không còn tồn tại.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('departments') || ! Schema::hasColumn('departments', 'leader_member_id')) {
            return;
        }

        Schema::table('departments', function (Blueprint $table): void {
            $table->dropColumn('leader_member_id');
        });
    }

    public function down(): void
    {
        if (! Schema::hasTable('departments') || Schema::hasColumn('departments', 'leader_member_id')) {
            return;
        }

        Schema::table('departments', function (Blueprint $table): void {
            $table->unsignedBigInteger('leader_member_id')->nullable()->after('type');
        });
    }
};

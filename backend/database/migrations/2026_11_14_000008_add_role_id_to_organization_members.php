<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Thêm `organization_members.role_id` — cột khóa ngoại trỏ tới vai trò duy nhất
 * của thành viên.
 *
 * Trước đây quan hệ nằm ở bảng nối `organization_member_roles` (n–n). Vì quy
 * tắc mới là **1 hồ sơ thành viên = đúng 1 vai trò**, ta thêm cột trực tiếp
 * để truy vấn đơn giản (`$member->role`) và dùng làm nguồn sự thật.
 *
 * Bảng `organization_member_roles` vẫn được giữ và đồng bộ để các truy vấn
 * cũ (`$role->members()`, `whereHas('roles')`) tiếp tục hoạt động.
 *
 * Backfill viết bằng PHP (không dùng `UPDATE ... JOIN` của MySQL) để migration
 * chạy được trên cả MySQL lẫn SQLite (môi trường test).
 */
return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasColumn('organization_members', 'role_id')) {
            Schema::table('organization_members', function (Blueprint $table): void {
                $table->foreignId('role_id')->nullable()->after('user_id')
                    ->constrained('roles')->nullOnDelete();
            });
        }

        // Backfill từ bảng nối — giữ vai trò có cấp bậc cao nhất.
        $highest = DB::table('organization_member_roles as omr')
            ->join('roles as r', 'r.id', '=', 'omr.role_id')
            ->groupBy('omr.member_id')
            ->selectRaw('omr.member_id, MAX(r.hierarchy_level) as max_level');

        $best = DB::table('organization_member_roles as omr')
            ->join('roles as r', 'r.id', '=', 'omr.role_id')
            ->joinSub($highest, 'h', function ($join): void {
                $join->on('h.member_id', '=', 'omr.member_id')
                    ->on('r.hierarchy_level', '=', 'h.max_level');
            })
            ->selectRaw('omr.member_id, omr.role_id');

        foreach ($best->get() as $row) {
            DB::table('organization_members')
                ->where('id', $row->member_id)
                ->update(['role_id' => $row->role_id]);
        }
    }

    public function down(): void
    {
        if (Schema::hasColumn('organization_members', 'role_id')) {
            Schema::table('organization_members', function (Blueprint $table): void {
                $table->dropForeign(['role_id']);
                $table->dropColumn('role_id');
            });
        }
    }
};

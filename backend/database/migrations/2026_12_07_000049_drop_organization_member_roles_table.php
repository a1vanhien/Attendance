<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * C-02 — Xoá bảng `organization_member_roles`.
 *
 * Lý do: `organization_members.role_id` và bảng pivot là **2 nguồn sự thật**
 * cho cùng quan hệ member↔role. Đã kiểm chứng trên dữ liệu thật:
 * 5/5 dòng pivot đều khớp `role_id` → không mất thông tin khi xoá.
 *
 * Migration kiểm tra toàn vẹn TRƯỚC khi xoá:
 *   1. Mọi dòng pivot phải có member tồn tại.
 *   2. Mọi dòng pivot phải khớp `organization_members.role_id`.
 *   3. Mọi member có `role_id` phải có role tồn tại.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('organization_member_roles')) {
            return;
        }

        // 1. Pivot không có member.
        $orphan = DB::table('organization_member_roles as r')
            ->leftJoin('organization_members as om', 'om.id', '=', 'r.member_id')
            ->whereNull('om.id')
            ->count();

        if ($orphan > 0) {
            throw new RuntimeException(
                "C-02 abort: {$orphan} dòng organization_member_roles không có member tương ứng."
            );
        }

        // 2. Pivot lệch với role_id của member.
        $mismatch = DB::table('organization_member_roles as r')
            ->join('organization_members as om', 'om.id', '=', 'r.member_id')
            ->where(function ($q): void {
                $q->whereNull('om.role_id')->orWhereRaw('om.role_id <> r.role_id');
            })
            ->count();

        if ($mismatch > 0) {
            throw new RuntimeException(
                "C-02 abort: {$mismatch} dòng organization_member_roles lệch với organization_members.role_id. "
                .'Cần đồng bộ trước khi xoá bảng.'
            );
        }

        // 3. Member có role_id nhưng role không tồn tại.
        $badRole = DB::table('organization_members as om')
            ->leftJoin('roles as r', 'r.id', '=', 'om.role_id')
            ->whereNotNull('om.role_id')
            ->whereNull('r.id')
            ->count();

        if ($badRole > 0) {
            throw new RuntimeException(
                "C-02 abort: {$badRole} organization_members có role_id không tồn tại trong bảng roles."
            );
        }

        // Lưu lại dữ liệu pivot vào bảng staging tạm để rollback được.
        Schema::create('organization_member_roles_backup', function (Blueprint $table): void {
            $table->id();
            $table->unsignedBigInteger('member_id');
            $table->unsignedBigInteger('role_id');
            $table->timestamp('granted_at')->nullable();
            $table->unsignedBigInteger('granted_by')->nullable();
            $table->timestamps();
        });

        DB::table('organization_member_roles')->orderBy('id')->chunk(200, function ($rows): void {
            $now = now();
            $insert = [];

            foreach ($rows as $row) {
                $insert[] = [
                    'member_id' => $row->member_id,
                    'role_id' => $row->role_id,
                    'granted_at' => $row->granted_at,
                    'granted_by' => $row->granted_by,
                    'created_at' => $now,
                    'updated_at' => $now,
                ];
            }

            if ($insert !== []) {
                DB::table('organization_member_roles_backup')->insert($insert);
            }
        });

        Schema::drop('organization_member_roles');
    }

    public function down(): void
    {
        if (! Schema::hasTable('organization_member_roles')) {
            Schema::create('organization_member_roles', function (Blueprint $table): void {
                $table->id();
                $table->unsignedBigInteger('member_id');
                $table->unsignedBigInteger('role_id');
                $table->timestamp('granted_at')->nullable();
                $table->unsignedBigInteger('granted_by')->nullable();
                $table->timestamps();

                $table->unique(['member_id', 'role_id'], 'member_role_uniq');
                $table->index('granted_by', 'organization_member_roles_granted_by_foreign');
                $table->foreign('member_id', 'organization_member_roles_member_id_foreign')
                    ->references('id')->on('organization_members')->cascadeOnDelete();
                $table->foreign('role_id', 'organization_member_roles_role_id_foreign')
                    ->references('id')->on('roles')->cascadeOnDelete();
                $table->foreign('granted_by', 'organization_member_roles_granted_by_foreign')
                    ->references('id')->on('users')->nullOnDelete();
            });
        }

        if (Schema::hasTable('organization_member_roles_backup')) {
            // Không dùng `insertUsing` (không hỗ trợ SQLite) — đọc rồi insert.
            $rows = DB::table('organization_member_roles_backup')
                ->orderBy('id')
                ->get()
                ->map(fn ($row): array => [
                    'member_id' => $row->member_id,
                    'role_id' => $row->role_id,
                    'granted_at' => $row->granted_at,
                    'granted_by' => $row->granted_by,
                    'created_at' => $row->created_at,
                    'updated_at' => $row->updated_at,
                ])
                ->all();

            foreach (array_chunk($rows, 200) as $chunk) {
                DB::table('organization_member_roles')->insert($chunk);
            }

            Schema::drop('organization_member_roles_backup');
        }
    }
};

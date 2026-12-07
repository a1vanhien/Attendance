<?php

use App\Support\Database\SchemaHelper;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * C-01 — Xoá 4 cột trùng định danh người dùng ở `organization_members`.
 *
 *   - `full_name`   → trùng `users.name`        (4465/4465 dòng khớp)
 *   - `email`       → trùng `users.email`       (4465/4465 dòng khớp)
 *   - `phone`       → trùng `users.phone`       (đã drift: 0/4465)
 *   - `avatar_path` → trùng `users.avatar_path` (4465/4465 dòng khớp)
 *
 * Đây là transitive dependency: `user_id → users.id → {name, email, phone, avatar}`.
 *
 * Migration kiểm tra toàn vẹn TRƯỚC khi xoá:
 *   1. Không có member nào thiếu `user` (orphan).
 *   2. Không có member nào có `email` khác `users.email` → nếu có, migration
 *      ABORT để không mất dữ liệu (cần quyết định của anh).
 */
return new class extends Migration
{
    public function up(): void
    {
        $has = fn (string $col): bool => Schema::hasColumn('organization_members', $col);

        // --- Kiểm tra orphan ---
        $orphan = DB::table('organization_members as om')
            ->leftJoin('users as u', 'u.id', '=', 'om.user_id')
            ->whereNull('u.id')
            ->count();

        if ($orphan > 0) {
            throw new RuntimeException(
                "C-01 abort: {$orphan} organization_members không có user tương ứng (orphan)."
            );
        }

        // --- Kiểm tra drift: email khác users.email ---
        if ($has('email')) {
            $drift = DB::table('organization_members as om')
                ->join('users as u', 'u.id', '=', 'om.user_id')
                ->where(function ($q): void {
                    $q->whereRaw('om.email <> u.email')
                        ->orWhere(function ($q2): void {
                            $q2->whereNull('om.email')->whereNotNull('u.email');
                        })
                        ->orWhere(function ($q3): void {
                            $q3->whereNotNull('om.email')->whereNull('u.email');
                        });
                })
                ->count();

            if ($drift > 0) {
                throw new RuntimeException(
                    "C-01 abort: {$drift} organization_members.email khác users.email. "
                    .'Cần quyết định giữ lại giá trị nào trước khi xoá cột.'
                );
            }
        }

        // --- Kiểm tra drift: full_name khác users.name ---
        if ($has('full_name')) {
            $drift = DB::table('organization_members as om')
                ->join('users as u', 'u.id', '=', 'om.user_id')
                ->whereRaw('om.full_name <> u.name')
                ->count();

            if ($drift > 0) {
                throw new RuntimeException(
                    "C-01 abort: {$drift} organization_members.full_name khác users.name."
                );
            }
        }

        // --- Xoá index liên quan tới các cột sắp bị xoá ---
        // MySQL tự loại index khi drop cột, nhưng SQLite thì không → phải
        // drop thủ công trước (nếu không sẽ lỗi "error in index ... after
        // drop column").
        SchemaHelper::dropIndexesForColumns('organization_members', ['full_name', 'email', 'phone', 'avatar_path']);

        // --- Xoá ---
        $drop = array_values(array_filter([
            $has('full_name') ? 'full_name' : null,
            $has('email') ? 'email' : null,
            $has('phone') ? 'phone' : null,
            $has('avatar_path') ? 'avatar_path' : null,
        ]));

        if ($drop !== []) {
            Schema::table('organization_members', function (Blueprint $table) use ($drop): void {
                $table->dropColumn($drop);
            });
        }
    }

    public function down(): void
    {
        Schema::table('organization_members', function (Blueprint $table): void {
            if (! Schema::hasColumn('organization_members', 'full_name')) {
                $table->string('full_name', 190)->default('')->after('role_id');
            }
            if (! Schema::hasColumn('organization_members', 'email')) {
                $table->string('email', 190)->nullable()->after('full_name');
            }
            if (! Schema::hasColumn('organization_members', 'phone')) {
                $table->string('phone', 700)->nullable()->after('email');
            }
            if (! Schema::hasColumn('organization_members', 'avatar_path')) {
                $table->string('avatar_path')->nullable()->after('gender');
            }
        });

        // Khôi phục dữ liệu từ `users` (subquery tường minh — SQLite không hỗ trợ
        // `UPDATE ... SET x = other_table.col`).
        DB::table('organization_members')->update([
            'full_name' => DB::raw('(SELECT u.name FROM users u WHERE u.id = organization_members.user_id)'),
            'email' => DB::raw('(SELECT u.email FROM users u WHERE u.id = organization_members.user_id)'),
            'avatar_path' => DB::raw('(SELECT u.avatar_path FROM users u WHERE u.id = organization_members.user_id)'),
        ]);
    }
};

<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Ràng buộc: MỖI SINH VIÊN CHỈ THUỘC 1 LỚP DUY NHẤT.
 *
 * - Bảng `class_members` lưu cả sinh viên (`role = 'student'`) lẫn giảng viên
 *   (`role = 'lecturer'` / `'assistant'`). Giảng viên được phụ trách N lớp →
 *   KHÔNG được ràng buộc unique.
 * - MySQL không hỗ trợ partial/filtered index → dùng **generated column**
 *   `student_member_id`: bằng `member_id` khi `role = 'student'`, NULL khi
 *   là giảng viên. UNIQUE trên cột này cho phép nhiều NULL (giảng viên) nhưng
 *   chặn trùng `member_id` cho sinh viên.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('class_members')) {
            return;
        }

        // 1. Dọn dữ liệu sai trước khi tạo ràng buộc: mỗi sinh viên chỉ giữ
        //    lại 1 lớp (bản ghi mới nhất), các bản ghi trùng còn lại bị xoá.
        $this->deduplicateStudents();

        // 2. Generated column.
        if (! Schema::hasColumn('class_members', 'student_member_id')) {
            Schema::table('class_members', function (Blueprint $table): void {
                $table->unsignedBigInteger('student_member_id')
                    ->nullable()
                    ->stored()
                    ->after('member_id');
            });
        }

        DB::statement(
            "UPDATE class_members SET student_member_id = member_id WHERE role = 'student'"
        );

        // 3. UNIQUE index — nhiều NULL được phép (giảng viên), sinh viên thì
        //    không được trùng `member_id`.
        Schema::table('class_members', function (Blueprint $table): void {
            $table->unique('student_member_id', 'class_member_student_uniq');
        });
    }

    public function down(): void
    {
        if (! Schema::hasTable('class_members')) {
            return;
        }

        Schema::table('class_members', function (Blueprint $table): void {
            $table->dropUnique('class_member_student_uniq');
        });

        Schema::table('class_members', function (Blueprint $table): void {
            $table->dropColumn('student_member_id');
        });
    }

    /**
     * Xoá các bản ghi `class_members` trùng sinh viên, giữ lại 1 lớp duy nhất.
     *
     * Chỉ xét bản ghi `role = 'student'` — giảng viên (`lecturer`/`assistant`)
     * được phụ trách nhiều lớp nên không đụng tới.
     */
    protected function deduplicateStudents(): void
    {
        $duplicates = DB::table('class_members')
            ->where('role', 'student')
            ->select('member_id')
            ->groupBy('member_id')
            ->havingRaw('COUNT(*) > 1')
            ->pluck('member_id');

        foreach ($duplicates as $memberId) {
            // Giữ bản ghi có `id` lớn nhất (ghi danh mới nhất), xoá các bản ghi cũ.
            $keepId = DB::table('class_members')
                ->where('member_id', $memberId)
                ->where('role', 'student')
                ->orderByDesc('id')
                ->value('id');

            DB::table('class_members')
                ->where('member_id', $memberId)
                ->where('role', 'student')
                ->when($keepId !== null, fn ($query) => $query->where('id', '!=', $keepId))
                ->delete();
        }
    }
};

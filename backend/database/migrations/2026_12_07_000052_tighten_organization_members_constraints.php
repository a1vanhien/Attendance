<?php

use App\Support\Database\SchemaHelper;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * C-12 — Siết ràng buộc `organization_members.status` + index hỗ trợ truy vấn.
 *
 * 1. `status` hiện NULLABLE nhưng model luôn gán giá trị hợp lệ
 *    (`accessibleStatuses()` = active|graduated) → chuẩn hoá NOT NULL.
 * 2. Bổ sung index cho các cột FK hay dùng để lọc (đã có UK phủ một phần).
 */
return new class extends Migration
{
    public function up(): void
    {
        // --- 1. status NOT NULL ---
        if (Schema::hasColumn('organization_members', 'status')) {
            $nullCount = DB::table('organization_members')
                ->whereNull('status')
                ->count();

            if ($nullCount > 0) {
                // Gán mặc định hợp lệ cho các dòng NULL trước khi siết.
                DB::table('organization_members')
                    ->whereNull('status')
                    ->update(['status' => 'active']);
            }

            Schema::table('organization_members', function (Blueprint $table): void {
                $table->enum('status', ['active', 'suspended', 'graduated', 'resigned'])
                    ->default('active')
                    ->change();
            });
        }

        // --- 2. Index hỗ trợ ---
        $indexes = [
            'member_org_status_idx' => ['organization_id', 'status'],
            'member_department_idx' => ['department_id'],
            'member_course_program_idx' => ['course_program_id'],
        ];

        $existing = SchemaHelper::indexes('organization_members');

        foreach ($indexes as $name => $columns) {
            if (! isset($existing[$name])) {
                Schema::table('organization_members', function (Blueprint $table) use ($name, $columns): void {
                    $table->index($columns, $name);
                });
            }
        }
    }

    public function down(): void
    {
        SchemaHelper::dropIndexes('organization_members', [
            'member_org_status_idx',
            'member_department_idx',
            'member_course_program_idx',
        ]);

        Schema::table('organization_members', function (Blueprint $table): void {
            $table->enum('status', ['active', 'suspended', 'graduated', 'resigned'])
                ->nullable()
                ->default('active')
                ->change();
        });
    }
};

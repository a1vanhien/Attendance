<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Tối ưu index cho truy vấn báo cáo (GĐ7 — hạng mục 7.7).
 *
 * Các truy vấn báo cáo luôn lọc theo `organization_id` rồi theo khoảng thời
 * gian (`checked_in_at`) và/hoặc `status`. Index hiện có chỉ phủ từng cột
 * riêng lẻ nên MySQL phải chọn 1 index rồi lọc bằng điều kiện còn lại.
 *
 * Index composite mới giúp:
 *  - `(organization_id, checked_in_at)` — báo cáo theo ngày / xu hướng.
 *  - `(organization_id, status, checked_in_at)` — báo cáo theo trạng thái.
 *  - `(organization_id, method, checked_in_at)` — báo cáo theo phương thức.
 *
 * Tương tự cho `attendance_sessions` (lọc theo `session_date`) và
 * `organization_members` (lọc theo `department_id`).
 */
return new class extends Migration
{
    public function up(): void
    {
        $this->addIndex('attendance_records', ['organization_id', 'checked_in_at'], 'record_org_checkedin_at_idx');

        $this->addIndex(
            'attendance_records',
            ['organization_id', 'status', 'checked_in_at'],
            'record_org_status_checkedin_idx'
        );

        $this->addIndex(
            'attendance_records',
            ['organization_id', 'method', 'checked_in_at'],
            'record_org_method_checkedin_idx'
        );

        $this->addIndex(
            'attendance_sessions',
            ['organization_id', 'session_date', 'status'],
            'session_org_date_status_idx'
        );

        $this->addIndex(
            'organization_members',
            ['organization_id', 'department_id', 'status'],
            'member_org_dept_status_idx'
        );
    }

    public function down(): void
    {
        $this->dropIndex('attendance_records', 'record_org_checkedin_at_idx');
        $this->dropIndex('attendance_records', 'record_org_status_checkedin_idx');
        $this->dropIndex('attendance_records', 'record_org_method_checkedin_idx');
        $this->dropIndex('attendance_sessions', 'session_org_date_status_idx');
        $this->dropIndex('organization_members', 'member_org_dept_status_idx');
    }

    /**
     * Thêm index composite nếu bảng/cột/index chưa tồn tại.
     *
     * @param  array<int, string>  $columns
     */
    protected function addIndex(string $table, array $columns, string $name): void
    {
        if (! Schema::hasTable($table)) {
            return;
        }

        foreach ($columns as $column) {
            if (! Schema::hasColumn($table, $column)) {
                return;
            }
        }

        if ($this->indexExists($table, $name)) {
            return;
        }

        Schema::table($table, function (Blueprint $blueprint) use ($columns, $name): void {
            $blueprint->index($columns, $name);
        });
    }

    /**
     * Xoá index nếu tồn tại.
     */
    protected function dropIndex(string $table, string $name): void
    {
        if (! Schema::hasTable($table) || ! $this->indexExists($table, $name)) {
            return;
        }

        Schema::table($table, function (Blueprint $blueprint) use ($name): void {
            $blueprint->dropIndex($name);
        });
    }

    /**
     * Kiểm tra index đã tồn tại trong bảng chưa.
     *
     * Dùng truy vấn trực tiếp vào `sqlite_master` / `information_schema` vì
     * Laravel 12 đã bỏ doctrine/dbal khỏi yêu cầu mặc định.
     */
    protected function indexExists(string $table, string $name): bool
    {
        $driver = DB::connection()->getDriverName();

        if ($driver === 'sqlite') {
            return DB::selectOne(
                'SELECT name FROM sqlite_master WHERE type = ? AND tbl_name = ? AND name = ?',
                ['index', $table, $name]
            ) !== null;
        }

        return DB::selectOne(
            'SELECT index_name FROM information_schema.statistics
             WHERE table_schema = DATABASE() AND table_name = ? AND index_name = ? LIMIT 1',
            [$table, $name]
        ) !== null;
    }
};

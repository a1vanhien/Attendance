<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * Bỏ loại đơn vị `classroom` (Lớp) khỏi `departments.type`.
 *
 * "Lớp" là khái niệm riêng (bảng `classes`) — không phải đơn vị tổ chức.
 * Cấu trúc đơn vị còn lại: Khoa → Ngành.
 *
 * Dữ liệu cũ loại `classroom` được chuyển về `major` (Ngành) để giữ liên kết
 * với thành viên / lớp học đang gắn vào.
 */
return new class extends Migration
{
    /**
     * Danh sách loại đơn vị hợp lệ sau khi thu gọn.
     *
     * @var array<int, string>
     */
    protected const TYPES = ['faculty', 'major'];

    public function up(): void
    {
        // Chuyển dữ liệu cũ về `major` trước khi thu hẹp ràng buộc.
        DB::table('departments')
            ->where('type', 'classroom')
            ->update(['type' => 'major']);

        $this->rewriteEnum(self::TYPES);
    }

    public function down(): void
    {
        $this->rewriteEnum(['faculty', 'major', 'classroom']);
    }

    /**
     * Khai báo lại cột `type` với danh sách giá trị mới.
     *
     * @param  array<int, string>  $types
     */
    protected function rewriteEnum(array $types): void
    {
        $driver = DB::connection()->getDriverName();

        $quoted = collect($types)
            ->map(fn (string $type): string => "'".$type."'")
            ->implode(', ');

        if ($driver === 'mysql') {
            DB::statement(
                "ALTER TABLE `departments` MODIFY `type` ENUM({$quoted}) NOT NULL DEFAULT 'faculty'"
            );

            return;
        }

        if ($driver === 'sqlite') {
            $this->rebuildSqliteTable($quoted);

            return;
        }

        DB::statement('ALTER TABLE departments DROP CONSTRAINT IF EXISTS departments_type_check');
        DB::statement(
            "ALTER TABLE departments ADD CONSTRAINT departments_type_check CHECK (type IN ({$quoted}))"
        );
    }

    /**
     * SQLite: dựng lại bảng `departments` với CHECK constraint mới.
     */
    protected function rebuildSqliteTable(string $quoted): void
    {
        DB::statement('PRAGMA foreign_keys = OFF');

        $createSql = <<<'SQL'
            CREATE TABLE departments_new (
                id INTEGER PRIMARY KEY AUTOINCREMENT,
                organization_id INTEGER NOT NULL,
                parent_id INTEGER NULL,
                code VARCHAR(50) NOT NULL,
                name VARCHAR(190) NOT NULL,
                type VARCHAR(30) NOT NULL DEFAULT 'faculty' CHECK (type IN (%s)),
                leader_member_id INTEGER NULL,
                sort_order INTEGER NOT NULL DEFAULT 0,
                created_at DATETIME NULL,
                updated_at DATETIME NULL,
                deleted_at DATETIME NULL,
                FOREIGN KEY (organization_id) REFERENCES organizations (id) ON DELETE CASCADE,
                FOREIGN KEY (parent_id) REFERENCES departments (id) ON DELETE CASCADE
            )
        SQL;

        DB::statement(sprintf($createSql, $quoted));

        DB::statement('INSERT INTO departments_new (id, organization_id, parent_id, code, name, type, leader_member_id, sort_order, created_at, updated_at, deleted_at) SELECT id, organization_id, parent_id, code, name, type, leader_member_id, sort_order, created_at, updated_at, deleted_at FROM departments');

        DB::statement('DROP TABLE departments');
        DB::statement('ALTER TABLE departments_new RENAME TO departments');
        DB::statement('CREATE INDEX departments_organization_id_foreign ON departments (organization_id)');
        DB::statement('CREATE INDEX departments_parent_id_foreign ON departments (parent_id)');
        DB::statement('CREATE UNIQUE INDEX departments_organization_id_code_unique ON departments (organization_id, code)');

        DB::statement('PRAGMA foreign_keys = ON');
    }
};

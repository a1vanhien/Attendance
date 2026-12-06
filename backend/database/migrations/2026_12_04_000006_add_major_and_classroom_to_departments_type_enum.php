<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Thêm 2 loại đơn vị mới: `major` (Ngành) và `classroom` (Lớp).
 *
 * Cấu trúc đơn vị 3 tầng của trường đại học:
 *  - Khoa  (`faculty`)  : cấp cao nhất, không có đơn vị cha.
 *  - Ngành (`major`)    : thuộc đúng 1 Khoa.
 *  - Lớp   (`classroom`): thuộc đúng 1 Ngành.
 *
 * Cột `type` là ENUM nên phải khai báo lại để thêm giá trị mới.
 */
return new class extends Migration
{
    /**
     * Danh sách loại đơn vị hợp lệ sau khi thêm.
     *
     * @var array<int, string>
     */
    protected const TYPES = [
        'faculty',
        'major',
        'classroom',
        'department',
        'division',
        'team',
    ];

    public function up(): void
    {
        $this->rewriteEnum(self::TYPES);
    }

    public function down(): void
    {
        // Về lại danh sách cũ (bỏ `major` / `classroom`).
        $this->rewriteEnum(['faculty', 'department', 'division', 'team']);
    }

    /**
     * Khai báo lại cột `type` với danh sách giá trị mới (MySQL yêu cầu
     * `MODIFY COLUMN`; SQLite / các nền tảng khác bỏ qua vì không hỗ trợ
     * CHECK trên ENUM).
     *
     * @param  array<int, string>  $types
     */
    protected function rewriteEnum(array $types): void
    {
        $driver = DB::connection()->getDriverName();

        if ($driver === 'mysql') {
            $quoted = collect($types)
                ->map(fn (string $type): string => "'".$type."'")
                ->implode(', ');

            DB::statement(
                "ALTER TABLE `departments` MODIFY `type` ENUM({$quoted}) NOT NULL DEFAULT 'department'"
            );

            return;
        }

        if ($driver === 'sqlite') {
            // SQLite không có ENUM thật — kiểm tra xem có CHECK constraint
            // không; nếu có thì bỏ ràng buộc cũ và tạo lại.
            $this->rebuildSqliteTable($types);

            return;
        }

        // PostgreSQL & các nền tảng khác: dùng CHECK constraint.
        Schema::table('departments', function (Blueprint $table) use ($types): void {
            $quoted = collect($types)
                ->map(fn (string $type): string => "'".$type."'")
                ->implode(', ');

            $table->string('type', 30)->default('department')->change();
        });

        DB::statement(
            "ALTER TABLE departments DROP CONSTRAINT IF EXISTS departments_type_check"
        );
        DB::statement(
            "ALTER TABLE departments ADD CONSTRAINT departments_type_check CHECK (type IN ({$quoted}))"
        );
    }

    /**
     * SQLite: dựng lại bảng `departments` với CHECK constraint mới.
     *
     * @param  array<int, string>  $types
     */
    protected function rebuildSqliteTable(array $types): void
    {
        $quoted = collect($types)
            ->map(fn (string $type): string => "'".$type."'")
            ->implode(', ');

        DB::statement('PRAGMA foreign_keys = OFF');

        $createSql = <<<'SQL'
            CREATE TABLE departments_new (
                id INTEGER PRIMARY KEY AUTOINCREMENT,
                organization_id INTEGER NOT NULL,
                parent_id INTEGER NULL,
                code VARCHAR(50) NOT NULL,
                name VARCHAR(190) NOT NULL,
                type VARCHAR(30) NOT NULL DEFAULT 'department' CHECK (type IN (%s)),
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

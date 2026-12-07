<?php

namespace App\Support\Database;

/**
 * Tiện ích thao tác schema tương thích cả MySQL/MariaDB lẫn SQLite.
 *
 * GĐ9 — bổ sung trong lúc chuẩn hóa 3NF: SQLite (dùng cho test suite) KHÔNG
 * tự loại index khi `DROP COLUMN`, nên phải drop index thủ công trước; MySQL thì
 * tự xử lý. Helper này gộp cả hai trường hợp.
 */
final class SchemaHelper
{
    /**
     * Lấy danh sách index của một bảng: ['index_name' => ['col1', 'col2'], ...].
     *
     * @return array<string, array<int, string>>
     */
    public static function indexes(string $table): array
    {
        $result = [];

        try {
            foreach (\Illuminate\Support\Facades\Schema::getIndexes($table) as $index) {
                $result[$index['name']] = $index['columns'];
            }
        } catch (\Throwable) {
            $result = self::indexesViaSql($table);
        }

        return $result;
    }

    /**
     * Dự phòng khi `Schema::getIndexes()` không khả dụng.
     *
     * @return array<string, array<int, string>>
     */
    private static function indexesViaSql(string $table): array
    {
        $connection = \Illuminate\Support\Facades\DB::connection();
        $driver = $connection->getDriverName();

        try {
            if ($driver === 'sqlite') {
                $rows = $connection->select(
                    'SELECT name, sql FROM sqlite_master WHERE type = ? AND tbl_name = ?',
                    ['index', $table]
                );

                $result = [];

                foreach ($rows as $row) {
                    $sql = (string) $row->sql;

                    if (! preg_match('/\(([^)]+)\)/', $sql, $m)) {
                        continue;
                    }

                    $columns = array_map(
                        fn (string $c): string => trim(trim($c), '`"[]'),
                        explode(',', $m[1])
                    );

                    $result[(string) $row->name] = $columns;
                }

                return $result;
            }

            $rows = $connection->select(
                'SELECT INDEX_NAME AS name, COLUMN_NAME AS column_name
                 FROM information_schema.STATISTICS
                 WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = ?',
                [$table]
            );

            $result = [];

            foreach ($rows as $row) {
                $result[(string) $row->name][] = (string) $row->column_name;
            }

            return $result;
        } catch (\Throwable) {
            return [];
        }
    }

    /**
     * Xoá các index có tên nằm trong danh sách (nếu tồn tại).
     *
     * @param  array<int, string>  $indexes
     */
    public static function dropIndexes(string $table, array $indexes): void
    {
        $existing = self::indexes($table);

        $targets = array_values(array_filter(
            $indexes,
            fn (string $name): bool => isset($existing[$name])
        ));

        self::dropIndexObjects($table, $targets);
    }

    /**
     * Xoá mọi index có **chứa** ít nhất một cột trong danh sách.
     *
     * Dùng khi drop cột: index nào đứng trên cột đó cũng phải bị xoá trước
     * (bắt buộc với SQLite, tuỳ chọn với MySQL).
     *
     * @param  array<int, string>  $columns
     */
    public static function dropIndexesForColumns(string $table, array $columns): void
    {
        if ($columns === []) {
            return;
        }

        $existing = self::indexes($table);
        $targets = [];

        foreach ($existing as $name => $indexColumns) {
            foreach ($indexColumns as $indexColumn) {
                if (in_array($indexColumn, $columns, true)) {
                    $targets[] = $name;

                    break;
                }
            }
        }

        self::dropIndexObjects($table, $targets);
    }

    /**
     * @param  array<int, string>  $targets
     */
    private static function dropIndexObjects(string $table, array $targets): void
    {
        if ($targets === []) {
            return;
        }

        \Illuminate\Support\Facades\Schema::table($table, function ($table) use ($targets): void {
            foreach ($targets as $index) {
                $table->dropIndex($index);
            }
        });
    }
}

<?php

namespace App\Services\Maintenance;

use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Schema;
use Throwable;

/**
 * Tách (partition) bảng nhật ký theo tháng — GĐ8 hạng mục 8.9.
 *
 * Vấn đề: bảng `activity_logs` liên tục tăng kích thước, làm chậm truy vấn
 * và backup. Giải pháp: mỗi tháng tạo một bảng vật lý riêng
 * (`activity_logs_YYYY_MM`) rồi chuyển dữ liệu tháng đó sang, cuối cùng
 * xoá bản gốc khỏi bảng chính.
 *
 * Cơ chế:
 *  1. Tạo bảng đích có cùng cấu trúc với bảng gốc (kèm index).
 *  2. `INSERT INTO activity_logs_YYYY_MM SELECT * FROM activity_logs
 *     WHERE created_at BETWEEN ...` — chuyển dữ liệu của tháng.
 *  3. `DELETE FROM activity_logs WHERE created_at BETWEEN ...` — dọn bảng gốc.
 *
 * Bảng đã tách vẫn được truy vấn như bảng thường; các báo cáo archive có
 * thể đọc trực tiếp từ `activity_logs_YYYY_MM`.
 *
 * Tương thích: MySQL 8 (InnoDB) và SQLite (dùng cho test).
 */
class LogPartitioner
{
    /**
     * Bảng gốc được tách.
     */
    public const SOURCE_TABLE = 'activity_logs';

    /**
     * Số tháng bảng partition được giữ lại (ngoài tháng hiện tại).
     */
    public const KEEP_MONTHS = 12;

    /**
     * Số tháng tối đa quét lùi khi tìm dữ liệu cần tách.
     */
    public const MAX_SCAN_MONTHS = 36;

    /**
     * Tách các tháng đủ cũ sang bảng riêng.
     *
     * Chỉ tách những tháng **đã kết thúc** và **nằm ngoài cửa sổ giữ lại**
     * (`KEEP_MONTHS` tháng gần nhất). Tháng hiện tại luôn ở lại bảng gốc.
     *
     * @return array<string, mixed>
     */
    public function partition(?Carbon $now = null): array
    {
        $now ??= now();

        $stats = [
            'partitioned' => [],
            'dropped' => [],
            'skipped' => [],
        ];

        foreach ($this->eligibleMonths($now) as $month) {
            $target = $this->targetTable($month);

            $count = $this->countInSource($month);

            if ($count === 0) {
                // Không có dữ liệu → không tạo bảng rỗng.
                $stats['skipped'][$target] = 'không có dữ liệu';

                continue;
            }

            if (Schema::hasTable($target)) {
                // Bảng đích đã tồn tại từ lần chạy trước → chỉ cần dọn bảng gốc.
                $moved = $this->moveExistingMonth($month, $target, copy: false);
            } else {
                $moved = $this->createAndFill($month, $target);
            }

            $stats['partitioned'][$target] = $moved;
        }

        // Dọn các bảng partition đã quá hạn giữ lại.
        $stats['dropped'] = $this->dropExpiredTables($now);

        return $stats;
    }

    /**
     * Các tháng đủ điều kiện để tách (đã kết thúc & ngoài cửa sổ giữ lại).
     *
     * @return array<int, Carbon>
     */
    protected function eligibleMonths(Carbon $now): array
    {
        $months = [];

        // Từ tháng cũ nhất quét tới tháng gần nhất (ngoài cửa sổ giữ lại).
        for ($i = self::MAX_SCAN_MONTHS; $i >= self::KEEP_MONTHS + 1; $i--) {
            $months[] = $now->copy()->startOfMonth()->subMonths($i);
        }

        return $months;
    }

    /**
     * Tên bảng đích của một tháng.
     */
    public function targetTable(Carbon $month): string
    {
        return self::SOURCE_TABLE.'_'.$month->format('Y_m');
    }

    /**
     * Đếm bản ghi của tháng trong bảng gốc.
     */
    protected function countInSource(Carbon $month): int
    {
        [$from, $to] = $this->monthRange($month);

        return (int) DB::table(self::SOURCE_TABLE)
            ->whereBetween('created_at', [$from, $to])
            ->count();
    }

    /**
     * Tạo bảng đích & chuyển dữ liệu của tháng.
     */
    protected function createAndFill(Carbon $month, string $target): int
    {
        try {
            $this->createLike(self::SOURCE_TABLE, $target);
        } catch (Throwable $e) {
            Log::warning('Không tạo được bảng partition log.', [
                'table' => $target,
                'error' => $e->getMessage(),
            ]);

            return 0;
        }

        return $this->moveExistingMonth($month, $target, copy: true);
    }

    /**
     * Tạo bảng có cùng cấu trúc (và index) với bảng nguồn.
     *
     * - MySQL: `CREATE TABLE target LIKE source` — sao cả index.
     * - SQLite: `CREATE TABLE target AS SELECT * FROM source WHERE 0` —
     *   sao cấu trúc cột (SQLite không hỗ trợ `LIKE`).
     */
    protected function createLike(string $source, string $target): void
    {
        $driver = DB::connection()->getDriverName();

        if ($driver === 'mysql' || $driver === 'mariadb') {
            DB::statement('CREATE TABLE `'.$target.'` LIKE `'.$source.'`');

            return;
        }

        DB::statement('CREATE TABLE "'.$target.'" AS SELECT * FROM "'.$source.'" WHERE 0');
    }

    /**
     * Chuyển (hoặc chỉ dọn) dữ liệu của một tháng sang bảng đích.
     */
    protected function moveExistingMonth(Carbon $month, string $target, bool $copy): int
    {
        $source = self::SOURCE_TABLE;

        [$from, $to] = $this->monthRange($month);

        $count = $this->countInSource($month);

        if ($count === 0) {
            return 0;
        }

        try {
            DB::transaction(function () use ($source, $target, $from, $to, $copy): void {
                if ($copy) {
                    DB::statement(
                        'INSERT INTO "'.$target.'" SELECT * FROM "'.$source.'" WHERE created_at BETWEEN ? AND ?',
                        [$from, $to]
                    );
                }

                DB::table($source)->whereBetween('created_at', [$from, $to])->delete();
            });
        } catch (Throwable $e) {
            Log::error('Không chuyển được dữ liệu log sang bảng partition.', [
                'table' => $target,
                'error' => $e->getMessage(),
            ]);

            return 0;
        }

        return $count;
    }

    /**
     * Xoá các bảng partition đã quá hạn giữ lại.
     *
     * @return array<int, string>
     */
    protected function dropExpiredTables(Carbon $now): array
    {
        $dropped = [];

        foreach ($this->partitionedTables() as $table) {
            $month = $this->parseTableMonth($table);

            if ($month === null) {
                continue;
            }

            if ($month->lt($now->copy()->startOfMonth()->subMonths(self::KEEP_MONTHS))) {
                Schema::dropIfExists($table);
                $dropped[] = $table;
            }
        }

        return $dropped;
    }

    /**
     * Danh sách bảng partition đã tồn tại.
     *
     * @return array<int, string>
     */
    public function partitionedTables(): array
    {
        $prefix = self::SOURCE_TABLE.'_';

        return array_values(array_filter(
            Schema::getTableListing(),
            fn (string $table): bool => str_starts_with($table, $prefix)
        ));
    }

    /**
     * Phân tích tên bảng `activity_logs_YYYY_MM` về tháng tương ứng.
     */
    protected function parseTableMonth(string $table): ?Carbon
    {
        $suffix = substr($table, strlen(self::SOURCE_TABLE) + 1);

        if (! preg_match('/^(\d{4})_(\d{2})$/', $suffix, $matches)) {
            return null;
        }

        try {
            return Carbon::createFromFormat('Y_m', $matches[1].'_'.$matches[2])->startOfMonth();
        } catch (Throwable) {
            return null;
        }
    }

    /**
     * Khoảng thời gian [từ, đến] của một tháng.
     *
     * @return array{0: string, 1: string}
     */
    protected function monthRange(Carbon $month): array
    {
        return [
            $month->copy()->startOfMonth()->toDateTimeString(),
            $month->copy()->endOfMonth()->toDateTimeString(),
        ];
    }
}

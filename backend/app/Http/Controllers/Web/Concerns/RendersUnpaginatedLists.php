<?php

namespace App\Http\Controllers\Web\Concerns;

use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;

/**
 * DANH SÁCH KHÔNG PHÂN TRANG.
 *
 * Mặc định các trang danh sách dùng `paginate()` → mỗi trang 20–50 dòng và
 * có phân trang ở chân bảng. Với hệ thống này, người dùng muốn **thấy hết
 * danh sách ngay** mà không phải bấm "trang 2, trang 3…".
 *
 * Vì vậy khi `config('attendance.unpaginated')` bật:
 *   - Truy vấn lấy TOÀN BỘ bản ghi (`get()`), không phân trang.
 *   - Không render khối phân trang (view tự kiểm tra `instanceof`).
 *   - Bảng cuộn BÊN TRONG (`.table-responsive` đã có `max-height` +
 *     `overflow:auto` + tiêu đề cột dính), nên trang không bị kéo dài.
 *
 * Vẫn giữ nguyên cơ chế tìm kiếm realtime: `fetch` lấy HTML mới rồi thay
 * thế bảng — không cần thay đổi gì ở tầng JS.
 */
trait RendersUnpaginatedLists
{
    /**
     * Lấy danh sách: phân trang hoặc toàn bộ (tuỳ cấu hình).
     *
     * @template TKey of int|string
     * @template TModel
     *
     * @param  Builder<TModel>  $query
     * @param  int|null  $perPage  Số bản ghi/trang khi bật phân trang.
     * @return LengthAwarePaginator<int, TModel>|Collection<int, TModel>
     */
    protected function listResults(Builder $query, ?int $perPage = null)
    {
        if ($this->shouldUnpaginate()) {
            return $query->get();
        }

        $perPage ??= (int) config('attendance.per_page', 20);

        return $query->paginate($perPage)->withQueryString();
    }

    /**
     * Danh sách có phân trang hay không?
     */
    protected function shouldUnpaginate(): bool
    {
        return (bool) config('attendance.unpaginated', false);
    }

    /**
     * View có cần render khối phân trang không?
     *
     * Dùng trong Blade: `@if ($items instanceof \Illuminate\Contracts\Pagination\LengthAwarePaginator)`.
     */
    protected function showsPagination(mixed $items): bool
    {
        return $items instanceof LengthAwarePaginator;
    }
}

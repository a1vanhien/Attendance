@props([
    /** Danh sách bản ghi (mảng / Paginator / Collection). */
    'items',
    /** Danh sách cột: ['label' => 'Mã', 'class' => 'text-nowrap', ...]. */
    'columns' => [],
    /** Nội dung mỗi ô — closure nhận ($item, $index). */
    'render' => null,
    /** Paginator để hiển thị phân trang gọn. */
    'paginator' => null,
    /** Slot thay thế cho phần thân (bỏ qua render). */
    'empty' => null,
    /** Số cột khi không có dữ liệu. */
    'emptyColumns' => 1,
])

@php
    $isEmpty = $items instanceof \Illuminate\Contracts\Pagination\Paginator
        ? $items->isEmpty()
        : (is_countable($items) && count($items) === 0);
@endphp

<div class="sap-table-scroll">
    <table class="table table-hover align-middle sap-table-compact mb-0">
        @if ($columns !== [])
            <thead>
                <tr>
                    @foreach ($columns as $column)
                        <th @class($column['class'] ?? null) @if (! empty($column['width'])) style="width: {{ $column['width'] }}" @endif>
                            {{ $column['label'] }}
                        </th>
                    @endforeach
                </tr>
            </thead>
        @endif

        <tbody>
            @forelse ($items as $item)
                @php $index = $items instanceof \Illuminate\Contracts\Pagination\Paginator ? $item->index : $loop->index; @endphp

                <tr @if (! empty($item->rowClass)) class="{{ $item->rowClass }}" @endif>
                    @if ($render !== null)
                        {{ $render($item, $index) }}
                    @endif
                </tr>
            @empty
                <tr>
                    <td colspan="{{ max($emptyColumns, count($columns)) }}">
                        {{ $empty ?? 'Không có dữ liệu' }}
                    </td>
                </tr>
            @endforelse
        </tbody>
    </table>
</div>

@if ($paginator !== null && $paginator->hasPages())
    @include('layouts.partials.pagination', ['paginator' => $paginator])
@endif

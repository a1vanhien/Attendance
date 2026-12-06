{{--
    PHÂN TRANG GỌN — Bootstrap 5, rút gọn cho vừa một hàng.

    Bootstrap mặc định hiển thị nhiều số trang + "Trang X / Y" → chiếm 2–3
    dòng và đẩy nội dung xuống. Phiên bản này:
      - 1 dòng: [◀] [1] [2] … [5] [▶]
      - Dùng chung cho mọi bảng trong hệ thống.
--}}
@if ($paginator->hasPages())
    <nav aria-label="Phân trang" class="sap-pagination-compact">
        <span class="sap-pagination-info">
            <i class="bi bi-list-ul me-1"></i>
            Hiển thị
            <strong>{{ $paginator->firstItem() }}–{{ $paginator->lastItem() }}</strong>
            trên <strong>{{ number_format($paginator->total()) }}</strong>
        </span>

        <ul class="pagination pagination-sm mb-0">
            @if ($paginator->onFirstPage())
                <li class="page-item disabled" aria-disabled="true">
                    <span class="page-link"><i class="bi bi-chevron-left"></i></span>
                </li>
            @else
                <li class="page-item">
                    <a class="page-link" href="{{ $paginator->previousPageUrl() }}" rel="prev" aria-label="Trang trước">
                        <i class="bi bi-chevron-left"></i>
                    </a>
                </li>
            @endif

            {{-- Trang đầu --}}
            <li class="page-item {{ $paginator->currentPage() === 1 ? 'active' : '' }}">
                <a class="page-link" href="{{ $paginator->url(1) }}">1</a>
            </li>

            {{-- Dấu "…" khi còn nhiều trang --}}
            @if ($paginator->currentPage() > 3)
                <li class="page-item disabled"><span class="page-link">…</span></li>
            @endif

            {{-- Các trang lân cận --}}
            @foreach (range(max(2, $paginator->currentPage() - 1), min($paginator->lastPage() - 1, $paginator->currentPage() + 1)) as $page)
                @if ($page > 1 && $page < $paginator->lastPage())
                    <li class="page-item {{ $page === $paginator->currentPage() ? 'active' : '' }}">
                        <a class="page-link" href="{{ $paginator->url($page) }}">{{ $page }}</a>
                    </li>
                @endif
            @endforeach

            {{-- Dấu "…" khi còn nhiều trang --}}
            @if ($paginator->currentPage() < $paginator->lastPage() - 2)
                <li class="page-item disabled"><span class="page-link">…</span></li>
            @endif

            {{-- Trang cuối --}}
            @if ($paginator->lastPage() > 1)
                <li class="page-item {{ $paginator->currentPage() === $paginator->lastPage() ? 'active' : '' }}">
                    <a class="page-link" href="{{ $paginator->url($paginator->lastPage()) }}">
                        {{ $paginator->lastPage() }}
                    </a>
                </li>
            @endif

            @if ($paginator->hasMorePages())
                <li class="page-item">
                    <a class="page-link" href="{{ $paginator->nextPageUrl() }}" rel="next" aria-label="Trang sau">
                        <i class="bi bi-chevron-right"></i>
                    </a>
                </li>
            @else
                <li class="page-item disabled" aria-disabled="true">
                    <span class="page-link"><i class="bi bi-chevron-right"></i></span>
                </li>
            @endif
        </ul>
    </nav>
@endif

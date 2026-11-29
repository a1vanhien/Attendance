{{--
    Menu thao tác 3 chấm dùng chung cho các bảng.

    Menu được CHUYỂN RA `document.body` (portal) bởi `resources/js/action-menu.js`
    nên không bị khung bảng cuộn cắt mất.

    Cú pháp:
        <x-action-menu id="session-{{ $session->id }}">
            <a class="dropdown-item" href="...">
                <i class="bi bi-eye me-2"></i>Chi tiết
            </a>

            <form method="POST" action="...">
                @csrf
                @method('DELETE')
                <button class="dropdown-item text-danger" type="submit">
                    <i class="bi bi-trash me-2"></i>Xoá
                </button>
            </form>
        </x-action-menu>

    Props:
        - `id`        : định danh duy nhất của menu (bắt buộc).
        - `align`     : `end` (mặc định) | `start`.
        - `label`     : nhãn tooltip của nút 3 chấm.
--}}
@props([
    'id',
    'align' => 'end',
    'label' => 'Thao tác',
])

<div class="dropdown">
    <button class="btn btn-sm btn-outline-secondary"
            type="button"
            data-sap-menu-toggle="{{ $id }}"
            aria-expanded="false"
            title="{{ $label }}"
            aria-label="{{ $label }}">
        <i class="bi bi-three-dots-vertical"></i>
    </button>

    <div class="dropdown-menu dropdown-menu-{{ $align === 'start' ? 'start' : 'end' }}"
         data-sap-menu data-sap-menu-for="{{ $id }}">
        {{ $slot }}
    </div>
</div>

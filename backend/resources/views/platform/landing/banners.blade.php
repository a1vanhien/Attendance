@extends('layouts.app')

@section('title', 'Banner trang chủ')

@section('content')
    <div class="d-flex flex-wrap justify-content-between align-items-center gap-2 mb-4">
        <div>
            <h1 class="h4 mb-1 fw-semibold">Banner trang chủ</h1>
            <p class="text-muted small mb-0">
                Ảnh hiển thị ở đầu trang chủ công khai. Chỉ ảnh — không chữ dán lên ảnh.
            </p>
        </div>
        <div class="d-flex gap-2">
            <a href="{{ route('platform.landing.posts.index') }}" class="btn btn-sm btn-light">
                <i class="bi bi-file-earmark-text me-1"></i> Bài viết
            </a>
            <a href="{{ route('home') }}" target="_blank" rel="noopener" class="btn btn-sm btn-outline-secondary">
                <i class="bi bi-box-arrow-up-right me-1"></i> Xem trang chủ
            </a>
        </div>
    </div>

    <div class="row g-3">
        {{-- ============ Danh sách banner ============ --}}
        <div class="col-12 col-lg-7">
            <div class="sap-card">
                <div class="sap-card-header">
                    <h2 class="sap-card-title">
                        <i class="bi bi-images me-1"></i>
                        Danh sách banner ({{ $banners->count() }})
                    </h2>
                </div>
                <div class="sap-card-body">
                    @forelse ($banners as $banner)
                        <div class="sap-landing-admin-item {{ $banner->is_active ? '' : 'is-off' }}">
                            <div class="sap-landing-admin-thumb">
                                <img src="{{ $banner->imageUrl() }}" alt="{{ $banner->title ?? 'Banner' }}">
                            </div>

                            <div class="sap-landing-admin-info">
                                <div class="fw-semibold small">
                                    {{ $banner->title ?? '(không có tiêu đề)' }}
                                </div>
                                <div class="text-muted small">
                                    {{ $banner->subtitle ?? '—' }}
                                </div>
                                <div class="sap-landing-admin-meta">
                                    <span class="badge text-bg-light border">
                                        <i class="bi bi-sort-down me-1"></i>{{ $banner->sort_order }}
                                    </span>
                                    @if ($banner->is_active)
                                        <span class="badge text-bg-success">Đang bật</span>
                                    @else
                                        <span class="badge text-bg-secondary">Đang tắt</span>
                                    @endif
                                    @if ($banner->link_url)
                                        <span class="badge text-bg-info">
                                            <i class="bi bi-link-45deg me-1"></i>có link
                                        </span>
                                    @endif
                                    @if ($banner->isVideo())
                                        <span class="badge text-bg-dark">
                                            <i class="bi bi-camera-video me-1"></i>video
                                        </span>
                                    @elseif ($banner->isAnimated())
                                        <span class="badge text-bg-primary">
                                            <i class="bi bi-stars me-1"></i>ảnh động
                                        </span>
                                    @endif
                                </div>
                            </div>

                            <div class="sap-landing-admin-actions">
                                <button type="button"
                                        class="btn btn-sm btn-light"
                                        title="Sửa"
                                        data-edit-banner="{{ $banner->getKey() }}"
                                        data-edit-title="{{ $banner->title }}"
                                        data-edit-subtitle="{{ $banner->subtitle }}"
                                        data-edit-link="{{ $banner->link_url }}"
                                        data-edit-sort="{{ $banner->sort_order }}"
                                        data-edit-active="{{ $banner->is_active ? '1' : '0' }}">
                                    <i class="bi bi-pencil"></i>
                                </button>

                                <form method="POST"
                                      action="{{ route('platform.landing.banners.toggle', $banner) }}">
                                    @csrf
                                    <button type="submit" class="btn btn-sm btn-light"
                                            title="{{ $banner->is_active ? 'Tắt' : 'Bật' }}">
                                        <i class="bi bi-{{ $banner->is_active ? 'toggle-on' : 'toggle-off' }}"></i>
                                    </button>
                                </form>

                                <form method="POST"
                                      action="{{ route('platform.landing.banners.destroy', $banner) }}"
                                      onsubmit="return confirm('Xoá banner này?')">
                                    @csrf
                                    @method('DELETE')
                                    <button type="submit" class="btn btn-sm btn-outline-danger" title="Xoá">
                                        <i class="bi bi-trash"></i>
                                    </button>
                                </form>
                            </div>
                        </div>
                    @empty
                        <p class="text-muted small mb-0 text-center py-4">
                            <i class="bi bi-inbox d-block fs-3 mb-2"></i>
                            Chưa có banner nào. Thêm banner đầu tiên ở cột bên phải.
                        </p>
                    @endforelse
                </div>
            </div>
        </div>

        {{-- ============ Thêm / sửa banner ============ --}}
        <div class="col-12 col-lg-5">
            <div class="sap-card">
                <div class="sap-card-header">
                    <h2 class="sap-card-title">
                        <i class="bi bi-plus-square me-1"></i>
                        <span id="sap-banner-form-title">Thêm banner</span>
                    </h2>
                </div>
                <div class="sap-card-body">
                    <form method="POST"
                          action="{{ route('platform.landing.banners.save') }}"
                          enctype="multipart/form-data"
                          id="sap-banner-form">
                        @csrf

                        <input type="hidden" name="banner_id" id="sap-banner-id" value="">

                        <div class="mb-3">
                            <label class="form-label small fw-medium" for="sap-banner-title">
                                Tiêu đề (hiện trên ảnh)
                            </label>
                            <input type="text" class="form-control" id="sap-banner-title"
                                   name="title" maxlength="200"
                                   value="{{ old('title') }}"
                                   placeholder="Ví dụ: Quản lý điểm danh thông minh">
                            <div class="form-text">Có thể để trống nếu chỉ muốn hiện ảnh.</div>
                        </div>

                        <div class="mb-3">
                            <label class="form-label small fw-medium" for="sap-banner-subtitle">
                                Phụ đề
                            </label>
                            <input type="text" class="form-control" id="sap-banner-subtitle"
                                   name="subtitle" maxlength="300"
                                   value="{{ old('subtitle') }}"
                                   placeholder="Ví dụ: Nhận diện khuôn mặt · GPS · Realtime">
                        </div>

                        <div class="mb-3">
                            <label class="form-label small fw-medium" for="sap-banner-link">
                                Liên kết khi bấm vào ảnh
                            </label>
                            <input type="text" class="form-control" id="sap-banner-link"
                                   name="link_url" maxlength="500"
                                   value="{{ old('link_url') }}"
                                   placeholder="https://... hoặc /dang-ky">
                        </div>

                        <div class="mb-3">
                            <label class="form-label small fw-medium" for="sap-banner-image">
                                Ảnh banner (tĩnh hoặc động)
                            </label>
                            <input type="file" class="form-control" id="sap-banner-image"
                                   name="image" accept="image/jpeg,image/png,image/webp,image/gif">
                            <div class="form-text">
                                JPG / PNG / WEBP / GIF, tối đa {{ number_format($maxKb / 1024, 1) }} MB.
                                Ảnh GIF hoặc WEBP động sẽ tự chạy.
                                Khuyến nghị 1920×640 px.
                            </div>
                        </div>

                        <div class="mb-3">
                            <label class="form-label small fw-medium" for="sap-banner-video">
                                Video banner (MP4 / WEBM) — tuỳ chọn
                            </label>
                            <input type="file" class="form-control" id="sap-banner-video"
                                   name="video" accept="video/mp4,video/webm">
                            <div class="form-text">
                                Video tự phát, không tiếng, lặp lại. Tối đa
                                {{ number_format($maxVideoKb / 1024, 1) }} MB.
                                Nếu có video thì ảnh ở trên sẽ bị thay thế.
                            </div>
                        </div>

                        <div class="row g-3 mb-3">
                            <div class="col-6">
                                <label class="form-label small fw-medium" for="sap-banner-sort">
                                    Thứ tự
                                </label>
                                <input type="number" class="form-control" id="sap-banner-sort"
                                       name="sort_order" min="0" value="{{ old('sort_order', 0) }}">
                                <div class="form-text">Số nhỏ hiện trước.</div>
                            </div>
                            <div class="col-6 d-flex align-items-end">
                                <div class="form-check mb-2">
                                    <input class="form-check-input" type="checkbox"
                                           id="sap-banner-active" name="is_active" value="1"
                                           {{ old('is_active', true) ? 'checked' : '' }}>
                                    <label class="form-check-label small" for="sap-banner-active">
                                        Đang bật
                                    </label>
                                </div>
                            </div>
                        </div>

                        <div class="d-flex gap-2">
                            <button type="submit" class="btn btn-primary">
                                <i class="bi bi-check-lg me-1"></i> Lưu banner
                            </button>
                            <button type="button" class="btn btn-light d-none" id="sap-banner-cancel">
                                Hủy sửa
                            </button>
                        </div>
                    </form>
                </div>
            </div>
        </div>
    </div>
@endsection

@push('scripts')
    <script>
        (function () {
            var form = document.getElementById('sap-banner-form');
            var idField = document.getElementById('sap-banner-id');
            var titleField = document.getElementById('sap-banner-form-title');
            var cancelBtn = document.getElementById('sap-banner-cancel');
            var fields = {
                title: document.getElementById('sap-banner-title'),
                subtitle: document.getElementById('sap-banner-subtitle'),
                link: document.getElementById('sap-banner-link'),
                sort: document.getElementById('sap-banner-sort'),
                active: document.getElementById('sap-banner-active'),
                image: document.getElementById('sap-banner-image')
            };

            function reset() {
                idField.value = '';
                form.reset();
                fields.title.value = '';
                fields.subtitle.value = '';
                fields.link.value = '';
                fields.sort.value = 0;
                fields.active.checked = true;
                fields.image.value = '';
                titleField.textContent = 'Thêm banner';
                cancelBtn.classList.add('d-none');
            }

            cancelBtn.addEventListener('click', reset);

            window.addEventListener('click', function (event) {
                var btn = event.target.closest('[data-edit-banner]');
                if (!btn) {
                    return;
                }

                event.preventDefault();

                idField.value = btn.dataset.editBanner;
                fields.title.value = btn.dataset.editTitle || '';
                fields.subtitle.value = btn.dataset.editSubtitle || '';
                fields.link.value = btn.dataset.editLink || '';
                fields.sort.value = btn.dataset.editSort || 0;
                fields.active.checked = btn.dataset.editActive === '1';
                titleField.textContent = 'Sửa banner';
                cancelBtn.classList.remove('d-none');

                form.scrollIntoView({ behavior: 'smooth', block: 'center' });
            });
        })();
    </script>
@endpush

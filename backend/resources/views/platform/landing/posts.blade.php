@extends('layouts.app')

@section('title', 'Bài viết trang chủ')

@section('content')
    <div class="d-flex flex-wrap justify-content-between align-items-center gap-2 mb-4">
        <div>
            <h1 class="h4 mb-1 fw-semibold">Bài viết trang chủ</h1>
            <p class="text-muted small mb-0">
                Tin tức &amp; hướng dẫn hiển thị ở mục bài viết trên trang chủ công khai.
            </p>
        </div>
        <div class="d-flex gap-2">
            <a href="{{ route('platform.landing.banners.index') }}" class="btn btn-sm btn-light">
                <i class="bi bi-images me-1"></i> Banner
            </a>
            <a href="{{ route('home') }}" target="_blank" rel="noopener" class="btn btn-sm btn-outline-secondary">
                <i class="bi bi-box-arrow-up-right me-1"></i> Xem trang chủ
            </a>
        </div>
    </div>

    <div class="row g-3">
        {{-- ============ Danh sách bài viết ============ --}}
        <div class="col-12 col-lg-7">
            <div class="sap-card">
                <div class="sap-card-header">
                    <h2 class="sap-card-title">
                        <i class="bi bi-file-earmark-text me-1"></i>
                        Danh sách bài viết ({{ $posts->count() }})
                    </h2>
                </div>
                <div class="sap-card-body">
                    @forelse ($posts as $post)
                        <div class="sap-landing-admin-item {{ $post->status === 'published' ? '' : 'is-off' }}">
                            <div class="sap-landing-admin-thumb">
                                @if ($post->coverUrl())
                                    <img src="{{ $post->coverUrl() }}" alt="{{ $post->title }}">
                                @else
                                    <span class="sap-landing-admin-nophoto">
                                        <i class="bi bi-image"></i>
                                    </span>
                                @endif
                            </div>

                            <div class="sap-landing-admin-info">
                                <div class="fw-semibold small">{{ $post->title }}</div>
                                <div class="text-muted small">
                                    {{ \App\Models\LandingPost::categoryLabel($post->category) }}
                                    @if ($post->published_at)
                                        · {{ $post->published_at->format('d/m/Y') }}
                                    @endif
                                    · {{ number_format($post->views) }} lượt xem
                                </div>
                                <div class="sap-landing-admin-meta">
                                    @if ($post->status === 'published')
                                        <span class="badge text-bg-success">Đã xuất bản</span>
                                    @elseif ($post->status === 'draft')
                                        <span class="badge text-bg-secondary">Bản nháp</span>
                                    @else
                                        <span class="badge text-bg-warning">Lưu trữ</span>
                                    @endif
                                    @if ($post->is_featured)
                                        <span class="badge text-bg-primary">
                                            <i class="bi bi-star-fill me-1"></i>Nổi bật
                                        </span>
                                    @endif
                                    <span class="badge text-bg-light border">
                                        <i class="bi bi-link-45deg me-1"></i>/bai-viet/{{ $post->slug }}
                                    </span>
                                </div>
                            </div>

                            <div class="sap-landing-admin-actions">
                                <button type="button"
                                        class="btn btn-sm btn-light"
                                        title="Sửa"
                                        data-edit-post="{{ $post->getKey() }}"
                                        data-edit-title="{{ $post->title }}"
                                        data-edit-slug="{{ $post->slug }}"
                                        data-edit-excerpt="{{ $post->excerpt }}"
                                        data-edit-body="{{ $post->body }}"
                                        data-edit-category="{{ $post->category }}"
                                        data-edit-status="{{ $post->status }}"
                                        data-edit-published="{{ $post->published_at?->format('Y-m-d\TH:i') }}"
                                        data-edit-featured="{{ $post->is_featured ? '1' : '0' }}">
                                    <i class="bi bi-pencil"></i>
                                </button>

                                <form method="POST"
                                      action="{{ route('platform.landing.posts.toggle', $post) }}">
                                    @csrf
                                    <button type="submit" class="btn btn-sm btn-light"
                                            title="{{ $post->status === 'published' ? 'Bỏ xuất bản' : 'Xuất bản' }}">
                                        <i class="bi bi-{{ $post->status === 'published' ? 'toggle-on' : 'toggle-off' }}"></i>
                                    </button>
                                </form>

                                <form method="POST"
                                      action="{{ route('platform.landing.posts.destroy', $post) }}"
                                      onsubmit="return confirm('Xoá bài viết này?')">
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
                            Chưa có bài viết nào. Viết bài đầu tiên ở cột bên phải.
                        </p>
                    @endforelse
                </div>
            </div>
        </div>

        {{-- ============ Thêm / sửa bài viết ============ --}}
        <div class="col-12 col-lg-5">
            <div class="sap-card">
                <div class="sap-card-header">
                    <h2 class="sap-card-title">
                        <i class="bi bi-plus-square me-1"></i>
                        <span id="sap-post-form-title">Viết bài mới</span>
                    </h2>
                </div>
                <div class="sap-card-body">
                    <form method="POST"
                          action="{{ route('platform.landing.posts.save') }}"
                          enctype="multipart/form-data"
                          id="sap-post-form">
                        @csrf

                        <input type="hidden" name="post_id" id="sap-post-id" value="">

                        <div class="mb-3">
                            <label class="form-label small fw-medium" for="sap-post-title">
                                Tiêu đề <span class="text-danger">*</span>
                            </label>
                            <input type="text" class="form-control @error('title') is-invalid @enderror"
                                   id="sap-post-title" name="title" maxlength="250" required
                                   value="{{ old('title') }}"
                                   placeholder="Ví dụ: Hướng dẫn điểm danh bằng nhận diện khuôn mặt">
                            @error('title')
                                <div class="invalid-feedback">{{ $message }}</div>
                            @enderror
                        </div>

                        <div class="mb-3">
                            <label class="form-label small fw-medium" for="sap-post-slug">
                                Đường dẫn (slug)
                            </label>
                            <input type="text" class="form-control" id="sap-post-slug"
                                   name="slug" maxlength="250"
                                   value="{{ old('slug') }}"
                                   placeholder="Bỏ trống để tự sinh từ tiêu đề">
                        </div>

                        <div class="mb-3">
                            <label class="form-label small fw-medium" for="sap-post-excerpt">
                                Tóm tắt
                            </label>
                            <textarea class="form-control" id="sap-post-excerpt" name="excerpt"
                                      rows="2" maxlength="500"
                                      placeholder="Đoạn giới thiệu ngắn hiển thị trên thẻ bài viết">{{ old('excerpt') }}</textarea>
                        </div>

                        <div class="mb-3">
                            <label class="form-label small fw-medium" for="sap-post-body">
                                Nội dung
                            </label>
                            <textarea class="form-control" id="sap-post-body" name="body"
                                      rows="8"
                                      placeholder="Nội dung đầy đủ của bài viết">{{ old('body') }}</textarea>
                        </div>

                        <div class="mb-3">
                            <label class="form-label small fw-medium" for="sap-post-cover">
                                Ảnh bìa
                            </label>
                            <input type="file" class="form-control" id="sap-post-cover"
                                   name="cover_image" accept="image/jpeg,image/png,image/webp,image/gif">
                            <div class="form-text">
                                JPG / PNG / WEBP / GIF, tối đa {{ number_format($maxKb / 1024, 1) }} MB.
                                Khuyến nghị 1200×630 px.
                            </div>
                        </div>

                        <div class="row g-3 mb-3">
                            <div class="col-6">
                                <label class="form-label small fw-medium" for="sap-post-category">
                                    Phân loại <span class="text-danger">*</span>
                                </label>
                                <select class="form-select" id="sap-post-category" name="category" required>
                                    @foreach ($categories as $value => $label)
                                        <option value="{{ $value }}"
                                            {{ old('category', 'tin-tuc') === $value ? 'selected' : '' }}>
                                            {{ $label }}
                                        </option>
                                    @endforeach
                                </select>
                            </div>
                            <div class="col-6">
                                <label class="form-label small fw-medium" for="sap-post-status">
                                    Trạng thái <span class="text-danger">*</span>
                                </label>
                                <select class="form-select" id="sap-post-status" name="status" required>
                                    <option value="draft" {{ old('status') === 'draft' ? 'selected' : '' }}>
                                        Bản nháp
                                    </option>
                                    <option value="published" {{ old('status', 'draft') === 'published' ? 'selected' : '' }}>
                                        Đã xuất bản
                                    </option>
                                    <option value="archived" {{ old('status') === 'archived' ? 'selected' : '' }}>
                                        Lưu trữ
                                    </option>
                                </select>
                            </div>
                        </div>

                        <div class="row g-3 mb-3">
                            <div class="col-7">
                                <label class="form-label small fw-medium" for="sap-post-published">
                                    Thời điểm xuất bản
                                </label>
                                <input type="datetime-local" class="form-control"
                                       id="sap-post-published" name="published_at"
                                       value="{{ old('published_at') }}">
                            </div>
                            <div class="col-5 d-flex align-items-end">
                                <div class="form-check mb-2">
                                    <input class="form-check-input" type="checkbox"
                                           id="sap-post-featured" name="is_featured" value="1"
                                           {{ old('is_featured') ? 'checked' : '' }}>
                                    <label class="form-check-label small" for="sap-post-featured">
                                        Nổi bật
                                    </label>
                                </div>
                            </div>
                        </div>

                        <div class="d-flex gap-2">
                            <button type="submit" class="btn btn-primary">
                                <i class="bi bi-check-lg me-1"></i> Lưu bài viết
                            </button>
                            <button type="button" class="btn btn-light d-none" id="sap-post-cancel">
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
            var form = document.getElementById('sap-post-form');
            var idField = document.getElementById('sap-post-id');
            var titleField = document.getElementById('sap-post-form-title');
            var cancelBtn = document.getElementById('sap-post-cancel');

            var fields = {
                title: document.getElementById('sap-post-title'),
                slug: document.getElementById('sap-post-slug'),
                excerpt: document.getElementById('sap-post-excerpt'),
                body: document.getElementById('sap-post-body'),
                category: document.getElementById('sap-post-category'),
                status: document.getElementById('sap-post-status'),
                published: document.getElementById('sap-post-published'),
                featured: document.getElementById('sap-post-featured'),
                cover: document.getElementById('sap-post-cover')
            };

            function reset() {
                idField.value = '';
                form.reset();
                fields.title.value = '';
                fields.slug.value = '';
                fields.excerpt.value = '';
                fields.body.value = '';
                fields.category.value = 'tin-tuc';
                fields.status.value = 'draft';
                fields.published.value = '';
                fields.featured.checked = false;
                fields.cover.value = '';
                titleField.textContent = 'Viết bài mới';
                cancelBtn.classList.add('d-none');
            }

            cancelBtn.addEventListener('click', reset);

            window.addEventListener('click', function (event) {
                var btn = event.target.closest('[data-edit-post]');
                if (!btn) {
                    return;
                }

                event.preventDefault();

                idField.value = btn.dataset.editPost;
                fields.title.value = btn.dataset.editTitle || '';
                fields.slug.value = btn.dataset.editSlug || '';
                fields.excerpt.value = btn.dataset.editExcerpt || '';
                fields.body.value = btn.dataset.editBody || '';
                fields.category.value = btn.dataset.editCategory || 'tin-tuc';
                fields.status.value = btn.dataset.editStatus || 'draft';
                fields.published.value = btn.dataset.editPublished || '';
                fields.featured.checked = btn.dataset.editFeatured === '1';
                titleField.textContent = 'Sửa bài viết';
                cancelBtn.classList.remove('d-none');

                form.scrollIntoView({ behavior: 'smooth', block: 'center' });
            });
        })();
    </script>
@endpush

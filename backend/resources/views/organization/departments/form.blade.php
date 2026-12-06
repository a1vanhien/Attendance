@extends('layouts.app')

@section('title', $department ? 'Sửa đơn vị' : 'Thêm đơn vị')

@section('content')
    <div class="d-flex flex-wrap justify-content-between align-items-center gap-2 mb-4">
        <div>
            <h1 class="h4 mb-1 fw-semibold">
                {{ $department ? 'Cập nhật đơn vị' : 'Thêm đơn vị mới' }}
            </h1>
            <p class="text-muted small mb-0">
                <a href="{{ route('organization.departments.index') }}" class="text-decoration-none">
                    <i class="bi bi-arrow-left me-1"></i>Quay lại danh sách
                </a>
            </p>
        </div>
    </div>

    <div class="row g-3">
        <div class="col-12 col-lg-8">
            <div class="sap-card">
                <div class="sap-card-header">
                    <h2 class="sap-card-title">Thông tin đơn vị</h2>
                </div>

                <div class="sap-card-body">
                    <form method="POST"
                          action="{{ $department
                              ? route('organization.departments.update', $department)
                              : route('organization.departments.store') }}">
                        @csrf
                        @if ($department)
                            @method('PUT')
                        @endif

                        <div class="row g-3">
                            <div class="col-12 col-md-4">
                                <label for="code" class="form-label small fw-medium">
                                    Mã đơn vị <span class="text-danger">*</span>
                                </label>
                                <input type="text" name="code" id="code" value="{{ old('code', $department?->code) }}"
                                       class="form-control @error('code') is-invalid @enderror" required
                                       placeholder="VD: KHCN">
                                @error('code')
                                    <div class="invalid-feedback">{{ $message }}</div>
                                @enderror
                            </div>

                            <div class="col-12 col-md-8">
                                <label for="name" class="form-label small fw-medium">
                                    Tên đơn vị <span class="text-danger">*</span>
                                </label>
                                <input type="text" name="name" id="name" value="{{ old('name', $department?->name) }}"
                                       class="form-control @error('name') is-invalid @enderror" required
                                       placeholder="VD: Khoa Công nghệ thông tin">
                                @error('name')
                                    <div class="invalid-feedback">{{ $message }}</div>
                                @enderror
                            </div>

                            <div class="col-12 col-md-6">
                                <label for="type" class="form-label small fw-medium">
                                    Loại đơn vị <span class="text-danger">*</span>
                                </label>
                                <select name="type" id="type"
                                        class="form-select @error('type') is-invalid @enderror" required>
                                    <option value="">-- Chọn loại --</option>
                                    @foreach ($types as $type)
                                        <option value="{{ $type }}" @selected(old('type', $department?->type) === $type)>
                                            {{ \App\Models\Department::typeLabel($type, $vertical ?? null) }}
                                        </option>
                                    @endforeach
                                </select>
                                @error('type')
                                    <div class="invalid-feedback">{{ $message }}</div>
                                @enderror
                            </div>

                            <div class="col-12 col-md-6">
                                <label for="parent_id" class="form-label small fw-medium">
                                    Đơn vị cha <span id="parent-required-mark" class="text-danger d-none">*</span>
                                </label>
                                <select name="parent_id" id="parent_id"
                                        class="form-select @error('parent_id') is-invalid @enderror">
                                    <option value="">— Chọn đơn vị cha —</option>
                                    @foreach ($parentOptions as $option)
                                        <option value="{{ $option['id'] }}"
                                                @selected((int) old('parent_id', $department?->parent_id) === (int) $option['id'])>
                                            {{ $option['name'] }} ({{ $option['code'] }})
                                        </option>
                                    @endforeach
                                </select>
                                @error('parent_id')
                                    <div class="invalid-feedback">{{ $message }}</div>
                                @enderror
                                <small class="text-muted" id="parent-hint">
                                    Danh sách đơn vị cha sẽ thay đổi theo loại đơn vị đã chọn.
                                </small>
                            </div>

                            <div class="col-12 col-md-4">
                                <label for="sort_order" class="form-label small fw-medium">Thứ tự hiển thị</label>
                                <input type="number" name="sort_order" id="sort_order"
                                       value="{{ old('sort_order', $department?->sort_order ?? 0) }}"
                                       class="form-control @error('sort_order') is-invalid @enderror"
                                       min="0" max="9999">
                                @error('sort_order')
                                    <div class="invalid-feedback">{{ $message }}</div>
                                @enderror
                            </div>
                        </div>

                        <div class="d-flex gap-2 mt-4">
                            <button type="submit" class="btn btn-primary">
                                <i class="bi bi-check-lg me-1"></i>{{ $department ? 'Lưu thay đổi' : 'Thêm đơn vị' }}
                            </button>
                            <a href="{{ route('organization.departments.index') }}" class="btn btn-outline-secondary">
                                Huỷ
                            </a>
                        </div>
                    </form>
                </div>
            </div>
        </div>

        <div class="col-12 col-lg-4">
            <div class="sap-card">
                <div class="sap-card-header">
                    <h2 class="sap-card-title">Hướng dẫn</h2>
                </div>
                <div class="sap-card-body">
                    <ul class="small text-muted ps-3 mb-0 d-flex flex-column gap-2">
                        <li>Mã đơn vị là duy nhất trong phạm vi tổ chức.</li>
                        <li>
                            Cơ cấu <strong>Khoa → Ngành</strong>:
                            <ul class="ps-3 mb-0 mt-1">
                                <li><strong>Khoa</strong> — cấp cao nhất, không có đơn vị cha.</li>
                                <li><strong>Ngành</strong> — phải thuộc đúng 1 Khoa.</li>
                            </ul>
                        </li>
                        <li>Không thể xoá đơn vị còn đơn vị con hoặc còn thành viên.</li>
                    </ul>
                </div>
            </div>
        </div>
    </div>
@endsection

@push('scripts')
    <script>
        (function () {
            const typeSelect = document.getElementById('type');
            const parentSelect = document.getElementById('parent_id');
            const hint = document.getElementById('parent-hint');
            const requiredMark = document.getElementById('parent-required-mark');

            if (! typeSelect || ! parentSelect ) {
                return;
            }

            // Danh sách đơn vị cha hợp lệ cho từng loại đơn vị.
            const optionsByType = @json($parentOptionsByType ?? []);
            const currentType = typeSelect.value;
            const currentParent = parentSelect.value;

            // Nhãn loại đơn vị -> để hiển thị hint cho người dùng.
            const typeLabels = @json(collect($types ?? [])->mapWithKeys(fn ($type) => [
                $type => \App\Models\Department::typeLabel($type, $vertical ?? null),
            ])->all());

            // Loại cấp cao nhất -> KHÔNG được chọn đơn vị cha.
            const ROOT_TYPES = ['faculty'];

            // Loại bắt buộc phải có cha -> danh sách chỉ có các khoa/ngành tương ứng.
            const PARENT_LABEL = {
                major: 'Khoa',
            };

            function rebuildParentOptions() {
                const type = typeSelect.value;
                const options = optionsByType[type] || [];

                parentSelect.innerHTML = '';

                // Khoa (cấp cao nhất) -> không có đơn vị cha.
                if ( ROOT_TYPES.includes(type) ) {
                    const empty = document.createElement('option');
                    empty.value = '';
                    empty.textContent = '— Không có (đơn vị cấp cao nhất) —';
                    parentSelect.appendChild(empty);
                    parentSelect.disabled = true;
                    parentSelect.value = '';

                    if ( hint ) {
                        hint.textContent = 'Khoa là đơn vị cấp cao nhất nên không có đơn vị cha.';
                    }

                    if ( requiredMark ) {
                        requiredMark.classList.add('d-none');
                    }

                    return;
                }

                parentSelect.disabled = false;

                const placeholder = document.createElement('option');
                placeholder.value = '';
                placeholder.textContent = '— Chọn đơn vị cha —';
                parentSelect.appendChild(placeholder);

                options.forEach(function (option) {
                    const el = document.createElement('option');
                    el.value = option.id;
                    el.textContent = option.name + ' (' + option.code + ')';
                    parentSelect.appendChild(el);
                });

                // Giữ lại lựa chọn cũ nếu vẫn hợp lệ.
                if ( currentParent && options.some(o => String(o.id) === String(currentParent)) ) {
                    parentSelect.value = currentParent;
                }

                if ( hint ) {
                    const label = PARENT_LABEL[type];
                    hint.textContent = label
                        ? 'Bắt buộc chọn 1 ' + label + ' (mỗi ' + typeLabels[type].toLowerCase() + ' chỉ thuộc 1 ' + label.toLowerCase() + ').'
                        : 'Danh sách đơn vị cha sẽ thay đổi theo loại đơn vị đã chọn.';
                }

                if ( requiredMark ) {
                    requiredMark.classList.toggle('d-none', ! label);
                }
            }

            typeSelect.addEventListener('change', rebuildParentOptions);

            rebuildParentOptions();
        })();
    </script>
@endpush

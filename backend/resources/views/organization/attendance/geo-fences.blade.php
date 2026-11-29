@extends('layouts.app')

@section('title', 'Vị trí điểm danh')

@section('content')
    <div class="d-flex flex-wrap justify-content-between align-items-center gap-2 mb-4">
        <div>
            <h1 class="h4 mb-1 fw-semibold">Vị trí điểm danh</h1>
            <p class="text-muted small mb-0">
                Cấu hình các vùng địa lý mà thành viên được phép điểm danh bằng GPS.
                Bấm trên bản đồ để chọn tâm vùng, kéo chuột để chỉnh bán kính.
            </p>
        </div>

        <button class="btn btn-primary" type="button" data-bs-toggle="modal" data-bs-target="#sap-fence-modal">
            <i class="bi bi-plus-lg me-1"></i>Thêm vị trí
        </button>
    </div>

    <div class="row g-3">
        {{-- ---------------- Bản đồ tổng quan ---------------- --}}
        <div class="col-12 col-xl-5">
            <div class="sap-card h-100">
                <div class="sap-card-header">
                    <h2 class="sap-card-title">
                        <i class="bi bi-map me-1"></i>Bản đồ vùng điểm danh
                    </h2>
                </div>

                <div class="sap-card-body">
                    <geo-map id="sap-fence-map"
                             height="480px"
                             center-lat="{{ $fences->first()?->latitude ?? 10.8231 }}"
                             center-lon="{{ $fences->first()?->longitude ?? 106.6297 }}"
                             fences="{{ json_encode($fences->map(fn ($f) => [
                                 'name' => $f->name,
                                 'latitude' => (float) $f->latitude,
                                 'longitude' => (float) $f->longitude,
                                 'radius_m' => (int) $f->radius_m,
                                 'is_default' => (bool) $f->is_default,
                             ])->values()) }}"></geo-map>

                    <p class="small text-muted mt-3 mb-0">
                        Bán kính được vẽ theo tỉ lệ thật (1 mét = 1 mét trên bản đồ).
                    </p>
                </div>
            </div>
        </div>

        {{-- ---------------- Danh sách ---------------- --}}
        <div class="col-12 col-xl-7">
            <div class="sap-card h-100">
                <div class="sap-card-header">
                    <h2 class="sap-card-title">Danh sách vị trí</h2>
                </div>

                <div class="sap-card-body">
                    <div class="table-responsive">
                        <table class="table align-middle mb-0">
                            <thead>
                                <tr>
                                    <th>Tên</th>
                                    <th>Đơn vị</th>
                                    <th>Toạ độ</th>
                                    <th class="text-center">Bán kính</th>
                                    <th class="text-center">Độ chính xác</th>
                                    <th class="text-center">Trạng thái</th>
                                    <th class="text-end">Thao tác</th>
                                </tr>
                            </thead>
                            <tbody>
                                @forelse ($fences as $fence)
                                    <tr>
                                        <td>
                                            <span class="fw-medium">{{ $fence->name }}</span>
                                            @if ($fence->is_default)
                                                <span class="badge text-bg-primary ms-1">Mặc định</span>
                                            @endif
                                            @if ($fence->address)
                                                <br><small class="text-muted">{{ $fence->address }}</small>
                                            @endif
                                        </td>
                                        <td>{{ $fence->department?->name ?? '—' }}</td>
                                        <td class="small font-monospace">
                                            {{ $fence->latitude }}, {{ $fence->longitude }}
                                        </td>
                                        <td class="text-center">{{ $fence->radius_m }} m</td>
                                        <td class="text-center">{{ $fence->max_accuracy_m }} m</td>
                                        <td class="text-center">
                                            @if ($fence->is_active)
                                                <span class="badge text-bg-success">Hoạt động</span>
                                            @else
                                                <span class="badge text-bg-secondary">Tạm dừng</span>
                                            @endif
                                        </td>
                                        <td class="text-end">
                                            <x-action-menu id="fence-{{ $fence->id }}">
                                                <button class="dropdown-item" type="button"
                                                        data-bs-toggle="modal"
                                                        data-bs-target="#sap-fence-modal"
                                                        data-fence="{{ json_encode([
                                                            'id' => $fence->id,
                                                            'name' => $fence->name,
                                                            'department_id' => $fence->department_id,
                                                            'latitude' => (float) $fence->latitude,
                                                            'longitude' => (float) $fence->longitude,
                                                            'radius_m' => $fence->radius_m,
                                                            'max_accuracy_m' => $fence->max_accuracy_m,
                                                            'is_default' => (bool) $fence->is_default,
                                                            'is_active' => (bool) $fence->is_active,
                                                            'address' => $fence->address,
                                                        ], JSON_HEX_APOS | JSON_HEX_QUOT) }}">
                                                    <i class="bi bi-pencil me-2"></i>Sửa vị trí
                                                </button>

                                                <hr class="dropdown-divider">

                                                <form method="POST"
                                                      action="{{ route('organization.attendance.geo-fences.destroy', $fence) }}"
                                                      onsubmit="return confirm('Xoá vị trí này?');">
                                                    @csrf
                                                    @method('DELETE')
                                                    <button type="submit" class="dropdown-item text-danger">
                                                        <i class="bi bi-trash me-2"></i>Xoá vị trí
                                                    </button>
                                                </form>
                                            </x-action-menu>
                                        </td>
                                    </tr>
                                @empty
                                    <tr>
                                        <td colspan="7" class="text-center text-muted py-4">
                                            Chưa có vị trí nào. Thêm vị trí để thành viên có thể điểm danh bằng GPS.
                                        </td>
                                    </tr>
                                @endforelse
                            </tbody>
                        </table>
                    </div>
                </div>
            </div>
        </div>
    </div>

    {{-- Modal thêm / sửa --}}
    <div class="modal fade" id="sap-fence-modal" tabindex="-1" aria-hidden="true">
        <div class="modal-dialog modal-xl modal-dialog-scrollable">
            <form class="modal-content" method="POST" id="sap-fence-form">
                @csrf
                <div class="modal-header">
                    <h5 class="modal-title" id="sap-fence-modal-title">Thêm vị trí</h5>
                    <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
                </div>

                <div class="modal-body">
                    <div class="row g-3">
                        {{-- Cột trái: bản đồ chọn vị trí --}}
                        <div class="col-12 col-lg-7">
                            <div class="sap-card h-100">
                                <div class="sap-card-header">
                                    <h6 class="sap-card-title mb-0">
                                        <i class="bi bi-map me-1"></i>Chọn tâm vùng điểm danh
                                    </h6>
                                </div>

                                <div class="sap-card-body">
                                    <geo-map id="sap-fence-picker"
                                             mode="picker"
                                             height="340px"></geo-map>

                                    <p class="small text-muted mt-2 mb-0">
                                        <i class="bi bi-cursor me-1"></i>
                                        Bấm trên bản đồ để đặt tâm vùng. Kéo marker để tinh chỉnh.
                                    </p>

                                    <button class="btn btn-sm btn-outline-primary mt-2" type="button" id="sap-fence-current">
                                        <i class="bi bi-crosshair me-1"></i>Dùng vị trí hiện tại của tôi
                                    </button>

                                    <div class="mt-3">
                                        <label class="form-label small fw-medium d-flex justify-content-between" for="fence-radius">
                                            <span>Bán kính vùng điểm danh</span>
                                            <strong id="fence-radius-value">150 m</strong>
                                        </label>

                                        <input type="range" class="form-range" id="fence-radius-slider"
                                               min="20" max="1000" step="10" value="150">
                                        <input type="hidden" id="fence-radius" name="radius_m" value="150">
                                    </div>
                                </div>
                            </div>
                        </div>

                        {{-- Cột phải: thông tin --}}
                        <div class="col-12 col-lg-5">
                            <div class="row g-3">
                                <div class="col-12">
                                    <label class="form-label small fw-medium" for="fence-name">Tên vị trí</label>
                                    <input type="text" class="form-control form-control-sm" id="fence-name"
                                           name="name" required maxlength="190">
                                </div>

                                <div class="col-12">
                                    <label class="form-label small fw-medium" for="fence-department">Đơn vị (không bắt buộc)</label>
                                    <select class="form-select form-select-sm" id="fence-department" name="department_id">
                                        <option value="">— Tất cả —</option>
                                        @foreach ($departments as $department)
                                            <option value="{{ $department->id }}">{{ $department->name }}</option>
                                        @endforeach
                                    </select>
                                </div>

                                <div class="col-6">
                                    <label class="form-label small fw-medium" for="fence-latitude">Vĩ độ</label>
                                    <input type="number" step="0.0000001" class="form-control form-control-sm"
                                           id="fence-latitude" name="latitude" required min="-90" max="90">
                                </div>

                                <div class="col-6">
                                    <label class="form-label small fw-medium" for="fence-longitude">Kinh độ</label>
                                    <input type="number" step="0.0000001" class="form-control form-control-sm"
                                           id="fence-longitude" name="longitude" required min="-180" max="180">
                                </div>

                                <div class="col-6">
                                    <label class="form-label small fw-medium" for="fence-accuracy">Độ chính xác tối đa (m)</label>
                                    <input type="number" class="form-control form-control-sm" id="fence-accuracy"
                                           name="max_accuracy_m" min="5" max="500" value="50">
                                </div>

                                <div class="col-12">
                                    <label class="form-label small fw-medium" for="fence-address">Địa chỉ</label>
                                    <input type="text" class="form-control form-control-sm" id="fence-address"
                                           name="address" maxlength="255">
                                </div>

                                <div class="col-12 d-flex gap-4">
                                    <div class="form-check">
                                        <input class="form-check-input" type="checkbox" id="fence-default" name="is_default" value="1">
                                        <label class="form-check-label small" for="fence-default">Vị trí mặc định</label>
                                    </div>

                                    <div class="form-check">
                                        <input class="form-check-input" type="checkbox" id="fence-active" name="is_active" value="1" checked>
                                        <label class="form-check-label small" for="fence-active">Đang hoạt động</label>
                                    </div>
                                </div>
                            </div>
                        </div>
                    </div>
                </div>

                <div class="modal-footer">
                    <button type="button" class="btn btn-outline-secondary" data-bs-dismiss="modal">Huỷ</button>
                    <button type="submit" class="btn btn-primary" id="sap-fence-submit">Lưu</button>
                </div>
            </form>
        </div>
    </div>
@endsection

@push('scripts')
    <script type="module">
        const storeUrl = @json(route('organization.attendance.geo-fences.store'));
        const updateUrl = @json(route('organization.attendance.geo-fences.update', ['geoFence' => 0]));
        const form = document.getElementById('sap-fence-form');
        const titleEl = document.getElementById('sap-fence-modal-title');
        const submitEl = document.getElementById('sap-fence-submit');
        const picker = document.getElementById('sap-fence-picker');
        const radiusSlider = document.getElementById('fence-radius-slider');
        const radiusInput = document.getElementById('fence-radius');
        const radiusValue = document.getElementById('fence-radius-value');

        // Bản đồ trong modal chỉ khởi tạo được sau khi modal hiển thị.
        let pickerReady = false;

        picker?.addEventListener('sap:map-ready', () => {
            pickerReady = true;
        });

        function syncRadius(value) {
            radiusInput.value = value;
            radiusValue.textContent = Number(value).toLocaleString('vi-VN') + ' m';
            picker?.setPickerRadius?.(Number(value));
        }

        radiusSlider?.addEventListener('input', (event) => {
            syncRadius(event.target.value);
        });

        // Chọn toạ độ trên bản đồ -> điền vào form.
        picker?.addEventListener('sap:map-pick', (event) => {
            const { latitude, longitude } = event.detail;

            form.querySelector('#fence-latitude').value = Number(latitude).toFixed(7);
            form.querySelector('#fence-longitude').value = Number(longitude).toFixed(7);

            // Vẽ lại vòng tròn bán kính theo giá trị slider hiện tại.
            picker?.setPickerRadius?.(Number(radiusInput.value));
        });

        // Dùng vị trí GPS hiện tại làm tâm vùng.
        document.getElementById('sap-fence-current')?.addEventListener('click', async (event) => {
            const button = event.currentTarget;

            button.disabled = true;

            try {
                const position = await window.sapGeolocation.getCurrentPosition();

                form.querySelector('#fence-latitude').value = position.latitude.toFixed(7);
                form.querySelector('#fence-longitude').value = position.longitude.toFixed(7);
                picker?.setPicker?.(position.latitude, position.longitude, Number(radiusInput.value));

                window.sapToast?.('Đã lấy vị trí hiện tại.', 'success');
            } catch (error) {
                window.sapToast?.(
                    error?.message ?? 'Không lấy được vị trí hiện tại.',
                    'error',
                );
            } finally {
                button.disabled = false;
            }
        });

        document.getElementById('sap-fence-modal')?.addEventListener('shown.bs.modal', () => {
            // Modal đã hiển thị -> bản đồ picker có kích thước và sẵn sàng.
            picker?._map?.invalidateSize();
            picker?.setMode?.('picker');
        });

        document.getElementById('sap-fence-modal')?.addEventListener('show.bs.modal', (event) => {
            const button = event.relatedTarget;
            const fence = button?.dataset?.fence ? JSON.parse(button.dataset.fence) : null;

            if (fence) {
                form.action = updateUrl.replace('/0/', '/' + fence.id + '/');
                form.querySelector('#fence-name').value = fence.name ?? '';
                form.querySelector('#fence-department').value = fence.department_id ?? '';
                form.querySelector('#fence-latitude').value = fence.latitude ?? '';
                form.querySelector('#fence-longitude').value = fence.longitude ?? '';
                form.querySelector('#fence-accuracy').value = fence.max_accuracy_m ?? 50;
                form.querySelector('#fence-address').value = fence.address ?? '';
                form.querySelector('#fence-default').checked = Boolean(fence.is_default);
                form.querySelector('#fence-active').checked = Boolean(fence.is_active);

                radiusSlider.value = fence.radius_m ?? 150;
                syncRadius(fence.radius_m ?? 150);

                titleEl.textContent = 'Cập nhật vị trí';
                submitEl.textContent = 'Cập nhật';

                // Đưa bản đồ tới vị trí đang sửa và đặt tâm vùng.
                picker?.setAttribute('center-lat', fence.latitude);
                picker?.setAttribute('center-lon', fence.longitude);
                picker?.setPicker?.(
                    Number(fence.latitude),
                    Number(fence.longitude),
                    Number(fence.radius_m ?? 150),
                );
            } else {
                form.action = storeUrl;
                form.reset();
                form.querySelector('#fence-accuracy').value = 50;
                form.querySelector('#fence-active').checked = true;

                radiusSlider.value = 150;
                syncRadius(150);

                titleEl.textContent = 'Thêm vị trí';
                submitEl.textContent = 'Lưu';

                picker?.setFences?.([]);
            }
        });
    </script>
@endpush

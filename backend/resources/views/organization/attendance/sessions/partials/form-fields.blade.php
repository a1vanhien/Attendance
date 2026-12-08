{{--
    Nội dung form phiên điểm danh — DÙNG CHUNG cho cả 2 chế độ:
      - Tạo phiên (mode = create)
      - Sửa phiên  (mode = edit)

    Biến cần có:
      $session             (null khi tạo, model AttendanceSession khi sửa)
      $methodOptions       (['face','gps','manual'])
      $selectedParticipants (array<int, array{id, full_name}>)
--}}
@php
    $isEditing = $session !== null && $session->exists;
    $selectedMethods = old('allowed_methods', $session?->allowed_methods ?? ['face', 'manual']);
    $gpsEnabled = in_array('gps', (array) $selectedMethods, true);
@endphp

<div class="row g-3">
    {{-- ================= THÔNG TIN PHIÊN ================= --}}
    <div class="col-12 col-lg-7">
        <div class="sap-card h-100">
            <div class="sap-card-body">
                <div class="row g-3">
                    <div class="col-12">
                        <label for="title" class="form-label small fw-medium">
                            Tiêu đề <span class="text-danger">*</span>
                        </label>
                        <input type="text" name="title" id="title"
                               value="{{ old('title', $session?->title) }}"
                               class="form-control @error('title') is-invalid @enderror" required
                               placeholder="VD: Buổi học 01 - Lập trình hướng đốiượng">
                        @error('title')
                            <div class="invalid-feedback">{{ $message }}</div>
                        @enderror
                    </div>

                    <div class="col-6 col-md-3">
                        <label for="session_date" class="form-label small fw-medium">
                            Ngày <span class="text-danger">*</span>
                        </label>
                        <input type="date" name="session_date" id="session_date"
                               value="{{ old('session_date', $session?->session_date?->format('Y-m-d') ?? now()->format('Y-m-d')) }}"
                               class="form-control form-control-sm @error('session_date') is-invalid @enderror" required>
                        @error('session_date')
                            <div class="invalid-feedback">{{ $message }}</div>
                        @enderror
                    </div>

                    <div class="col-6 col-md-3">
                        <label for="start_time" class="form-label small fw-medium">
                            Bắt đầu <span class="text-danger">*</span>
                        </label>
                        <input type="datetime-local" name="start_time" id="start_time"
                               value="{{ old('start_time', $session?->start_time?->format('Y-m-d\TH:i') ?? now()->format('Y-m-d\TH:i')) }}"
                               class="form-control form-control-sm @error('start_time') is-invalid @enderror" required>
                        @error('start_time')
                            <div class="invalid-feedback">{{ $message }}</div>
                        @enderror
                    </div>

                    <div class="col-6 col-md-3">
                        <label for="end_time" class="form-label small fw-medium">Kết thúc</label>
                        <input type="datetime-local" name="end_time" id="end_time"
                               value="{{ old('end_time', $session?->end_time?->format('Y-m-d\TH:i')) }}"
                               class="form-control form-control-sm @error('end_time') is-invalid @enderror">
                        @error('end_time')
                            <div class="invalid-feedback">{{ $message }}</div>
                        @enderror
                    </div>

                    <div class="col-6 col-md-3">
                        <label for="late_after_minutes" class="form-label small fw-medium">
                            Muộn sau (phút)
                        </label>
                        <input type="number" name="late_after_minutes" id="late_after_minutes"
                               value="{{ old('late_after_minutes', $session?->late_after_minutes ?? config('attendance.session.default_late_after_minutes')) }}"
                               class="form-control form-control-sm @error('late_after_minutes') is-invalid @enderror"
                               min="0" max="240">
                        @error('late_after_minutes')
                            <div class="invalid-feedback">{{ $message }}</div>
                        @enderror
                    </div>

                    {{-- Phương thức điểm danh --}}
                    <div class="col-12">
                        <label class="form-label small fw-medium d-block mb-1">
                            Phương thức điểm danh <span class="text-danger">*</span>
                        </label>

                        <div class="d-flex flex-wrap gap-3" id="sap-method-options">
                            @foreach ($methodOptions as $method)
                                <div class="form-check mb-0">
                                    <input class="form-check-input" type="checkbox"
                                           name="allowed_methods[]" value="{{ $method }}"
                                           id="method_{{ $method }}"
                                           data-method="{{ $method }}"
                                           @checked(in_array($method, (array) $selectedMethods, true))>
                                    <label class="form-check-label small" for="method_{{ $method }}">
                                        {{ \App\Http\Controllers\Web\Organization\AttendanceMethodController::methodLabel($method) }}
                                    </label>
                                </div>
                            @endforeach
                        </div>

                        @error('allowed_methods')
                            <div class="text-danger small mt-1">{{ $message }}</div>
                        @enderror

                        <div class="text-danger small mt-1 d-none" id="sap-method-error">
                            Phải chọn ít nhất một phương thức điểm danh.
                        </div>
                    </div>

                    {{-- TTL của mã QR (chỉ hiện khi bật phương thức QR) --}}
                    <div class="col-12 d-none" id="sap-qr-ttl-block">
                        <label class="form-label small fw-medium d-flex justify-content-between"
                               for="qr_ttl_seconds">
                            <span>
                                <i class="bi bi-clock-history me-1"></i>Thời gian hiệu lực của mã QR
                            </span>
                            <strong id="sap-qr-ttl-value">
                                {{ old('qr_ttl_seconds', $session?->qr_ttl_seconds ?? config('attendance.qr.ttl_seconds', 30)) }}s
                            </strong>
                        </label>

                        <input type="range" class="form-range" id="sap-qr-ttl-slider"
                               min="{{ config('attendance.qr.min_ttl_seconds', 10) }}"
                               max="{{ config('attendance.qr.max_ttl_seconds', 300) }}"
                               step="5"
                               value="{{ old('qr_ttl_seconds', $session?->qr_ttl_seconds ?? config('attendance.qr.ttl_seconds', 30)) }}">

                        <input type="hidden" name="qr_ttl_seconds" id="qr_ttl_seconds"
                               value="{{ old('qr_ttl_seconds', $session?->qr_ttl_seconds ?? config('attendance.qr.ttl_seconds', 30)) }}">

                        <small class="text-muted">
                            Mã QR tự đổi sau khoảng thời gian này. Khi có mã mới, mã cũ
                            <strong>hết hạn ngay</strong> và không quét được nữa.
                        </small>
                    </div>

                    {{-- Danh sách tham gia --}}
                    <div class="col-12">
                        <div class="d-flex flex-wrap justify-content-between align-items-center gap-2 mb-1">
                            <label class="form-label small fw-medium mb-0">
                                <i class="bi bi-people me-1"></i>Danh sách tham gia
                                <span class="badge text-bg-light border ms-1" id="sap-roster-count">
                                    {{ count($selectedParticipants ?? []) }}
                                </span>
                            </label>

                            <div class="d-flex gap-2">
                                <button type="button" class="btn btn-sm btn-outline-primary"
                                        data-bs-toggle="modal"
                                        data-bs-target="#sap-participant-picker-modal"
                                        data-picker-mode="pick"
                                        data-enroll-url="{{ route('organization.attendance.sessions.participants') }}"
                                        data-enroll-store-url="{{ route('organization.attendance.sessions.store') }}"
                                        data-enroll-course-name="Phiên điểm danh">
                                    <i class="bi bi-person-plus me-1"></i>Thêm sinh viên
                                </button>

                                <button type="button" class="btn btn-sm btn-outline-secondary d-none"
                                        id="sap-roster-clear">
                                    <i class="bi bi-x-circle me-1"></i>Bỏ chọn
                                </button>
                            </div>
                        </div>

                        {{-- Danh sách sinh viên đã chọn --}}
                        <div class="border rounded p-2 bg-body-tertiary"
                             id="sap-roster-list"
                             style="max-height: 180px; overflow-y: auto;">
                            <p class="text-muted small mb-0" id="sap-roster-empty">
                                Chưa chọn sinh viên nào.
                            </p>
                        </div>

                        {{-- Input ẩn chứa danh sách id sinh viên đã chọn.
                             Danh sách được dựng lại bởi JS (`syncRosterInputs`) nên
                             không cần render sẵn ở server. --}}
                        <div id="sap-roster-inputs"></div>
                    </div>
                </div>
            </div>
        </div>
    </div>

    {{-- ================= VỊ TRÍ ĐIỂM DANH (chỉ khi bật GPS) ================= --}}
    <div class="col-12 col-lg-5">
        <div class="sap-card h-100 d-none" id="sap-gps-block">
            <div class="sap-card-body">
                <div class="d-flex flex-wrap justify-content-between align-items-center gap-2 mb-2">
                    <label class="form-label small fw-medium mb-0">
                        <i class="bi bi-map me-1"></i>Vị trí điểm danh
                    </label>
                    <span class="badge text-bg-light border" id="sap-session-map-status">
                        Chưa đặt vị trí
                    </span>
                </div>

                <geo-map id="sap-session-map"
                         mode="picker"
                         height="260px"
                         center-lat="{{ old('gps_latitude', $session?->gps_latitude) ?? 10.8231 }}"
                         center-lon="{{ old('gps_longitude', $session?->gps_longitude) ?? 106.6297 }}"></geo-map>

                <div class="mt-2">
                    <label class="form-label small fw-medium d-flex justify-content-between" for="sap-session-radius">
                        <span>Bán kính vùng điểm danh</span>
                        <strong id="sap-session-radius-value">
                            {{ old('gps_radius_m', $session?->gps_radius_m ?? config('attendance.geofence.default_radius_m')) }} m
                        </strong>
                    </label>

                    <input type="range" class="form-range" id="sap-session-radius-slider"
                           min="20" max="2000" step="10"
                           value="{{ old('gps_radius_m', $session?->gps_radius_m ?? config('attendance.geofence.default_radius_m')) }}">
                    <input type="hidden" name="gps_radius_m" id="gps_radius_m"
                           value="{{ old('gps_radius_m', $session?->gps_radius_m ?? config('attendance.geofence.default_radius_m')) }}">
                </div>

                <div class="row g-2 mt-1">
                    <div class="col-6">
                        <label class="form-label small fw-medium" for="gps_latitude">Vĩ độ</label>
                        <input type="number" step="0.0000001" class="form-control form-control-sm"
                               id="gps_latitude" name="gps_latitude"
                               value="{{ old('gps_latitude', $session?->gps_latitude) }}"
                               min="-90" max="90" placeholder="Chọn trên bản đồ">
                    </div>

                    <div class="col-6">
                        <label class="form-label small fw-medium" for="gps_longitude">Kinh độ</label>
                        <input type="number" step="0.0000001" class="form-control form-control-sm"
                               id="gps_longitude" name="gps_longitude"
                               value="{{ old('gps_longitude', $session?->gps_longitude) }}"
                               min="-180" max="180" placeholder="Chọn trên bản đồ">
                    </div>
                </div>

                {{-- Bật phương thức GPS mà chưa có toạ độ → bắt buộc phải chọn vị trí. --}}
                <div class="text-danger small mt-1 d-none" id="sap-gps-error">
                    Phương thức điểm danh GPS yêu cầu phải chọn vị trí điểm danh.
                </div>

                <div class="d-flex flex-wrap gap-2 mt-2">
                    <button class="btn btn-sm btn-outline-primary" type="button" id="sap-session-current">
                        <i class="bi bi-crosshair me-1"></i>Vị trí hiện tại
                    </button>

                    <button class="btn btn-sm btn-outline-secondary" type="button" id="sap-session-clear">
                        <i class="bi bi-x-circle me-1"></i>Bỏ vị trí
                    </button>
                </div>

                @error('gps_latitude')
                    <div class="text-danger small mt-2">{{ $message }}</div>
                @enderror
                @error('gps_longitude')
                    <div class="text-danger small mt-2">{{ $message }}</div>
                @enderror
            </div>
        </div>
    </div>
</div>

<div class="d-flex flex-wrap gap-2 mt-3">
    <button type="submit" class="btn btn-primary btn-sm">
        <i class="bi bi-check-lg me-1"></i>{{ $isEditing ? 'Lưu thay đổi' : 'Tạo phiên' }}
    </button>

    <a href="{{ route('organization.attendance.sessions.index') }}" class="btn btn-outline-secondary btn-sm">Huỷ</a>

    @unless ($isEditing)
        <div class="form-check ms-2 align-self-center">
            <input class="form-check-input" type="checkbox" name="start_now" value="1"
                   id="start_now" @checked(old('start_now'))>
            <label class="form-check-label small" for="start_now">
                <i class="bi bi-play-circle me-1"></i>Tạo &amp; mở ngay
            </label>
        </div>
    @endunless
</div>

{{--
    Nội dung form phiên điểm danh — dùng chung cho:
      - Trang form riêng (`organization.attendance.sessions.form`)
      - Modal sửa/tạo trong danh sách (`organization.attendance.sessions.partials.form-modal`)

    Biến cần có: $session, $classes, $methodOptions, $rosterClasses,
                  $selectedParticipants, $fences, $sessionFencesJson, $vertical
    Biến tuỳ chọn: $isModal (true khi nằm trong modal)
--}}
<div class="row g-3">
    <div class="col-12 col-xl-7">
        <div class="sap-card">
            <div class="sap-card-header">
                <h2 class="sap-card-title">Thông tin phiên</h2>
            </div>

            <div class="sap-card-body">
                <div class="row g-3">
                    <div class="col-12 col-md-8">
                        <label for="title" class="form-label small fw-medium">
                            Tiêu đề <span class="text-danger">*</span>
                        </label>
                        <input type="text" name="title" id="title"
                               value="{{ old('title', $session?->title) }}"
                               class="form-control @error('title') is-invalid @enderror" required
                               placeholder="VD: Buổi học 01 - Lập trình hướng đối tượng">
                        @error('title')
                            <div class="invalid-feedback">{{ $message }}</div>
                        @enderror
                    </div>

                    <div class="col-12 col-md-4">
                        <label for="class_id" class="form-label small fw-medium">{{ $vertical->classLabel ?? 'Lớp học' }}</label>
                        <select name="class_id" id="class_id"
                                class="form-select @error('class_id') is-invalid @enderror">
                            <option value="">— Không gắn lớp —</option>
                            @foreach ($classes as $classroom)
                                <option value="{{ $classroom->getKey() }}"
                                        @selected((int) old('class_id', $session?->class_id) === $classroom->getKey())>
                                    {{ $classroom->name }}
                                </option>
                            @endforeach
                        </select>
                        @error('class_id')
                            <div class="invalid-feedback">{{ $message }}</div>
                        @enderror
                    </div>

                    <div class="col-12 col-md-4">
                        <label for="session_date" class="form-label small fw-medium">
                            Ngày <span class="text-danger">*</span>
                        </label>
                        <input type="date" name="session_date" id="session_date"
                               value="{{ old('session_date', $session?->session_date?->format('Y-m-d') ?? now()->format('Y-m-d')) }}"
                               class="form-control @error('session_date') is-invalid @enderror" required>
                        @error('session_date')
                            <div class="invalid-feedback">{{ $message }}</div>
                        @enderror
                    </div>

                    <div class="col-12 col-md-4">
                        <label for="start_time" class="form-label small fw-medium">
                            Bắt đầu <span class="text-danger">*</span>
                        </label>
                        <input type="datetime-local" name="start_time" id="start_time"
                               value="{{ old('start_time', $session?->start_time?->format('Y-m-d\TH:i') ?? now()->format('Y-m-d\TH:i')) }}"
                               class="form-control @error('start_time') is-invalid @enderror" required>
                        @error('start_time')
                            <div class="invalid-feedback">{{ $message }}</div>
                        @enderror
                    </div>

                    <div class="col-12 col-md-4">
                        <label for="end_time" class="form-label small fw-medium">Kết thúc</label>
                        <input type="datetime-local" name="end_time" id="end_time"
                               value="{{ old('end_time', $session?->end_time?->format('Y-m-d\TH:i')) }}"
                               class="form-control @error('end_time') is-invalid @enderror">
                        @error('end_time')
                            <div class="invalid-feedback">{{ $message }}</div>
                        @enderror
                    </div>

                    <div class="col-12 col-md-4">
                        <label for="late_after_minutes" class="form-label small fw-medium">
                            Sau phút thứ tính là muộn
                        </label>
                        <input type="number" name="late_after_minutes" id="late_after_minutes"
                               value="{{ old('late_after_minutes', $session?->late_after_minutes ?? config('attendance.session.default_late_after_minutes')) }}"
                               class="form-control @error('late_after_minutes') is-invalid @enderror"
                               min="0" max="240">
                        @error('late_after_minutes')
                            <div class="invalid-feedback">{{ $message }}</div>
                        @enderror
                    </div>

                    <div class="col-12 col-md-4">
                        <label for="qr_ttl_seconds" class="form-label small fw-medium">
                            Chu kỳ xoay mã QR (giây)
                        </label>
                        <input type="number" name="qr_ttl_seconds" id="qr_ttl_seconds"
                               value="{{ old('qr_ttl_seconds', $session?->qr_ttl_seconds ?? config('attendance.qr.ttl_seconds')) }}"
                               class="form-control @error('qr_ttl_seconds') is-invalid @enderror"
                               min="15" max="60">
                        <div class="form-text">
                            Mã trên màn hình được làm mới mỗi chu kỳ này.
                            Đường dẫn trong mã có thời gian hiệu lực
                            <strong>{{ (int) config('attendance.qr.link_ttl_seconds', 300) }} giây</strong>
                            (tối đa {{ (int) config('attendance.qr.link_max_ttl_minutes', 30) }} phút
                            hoặc tới khi phiên kết thúc).
                        </div>
                        @error('qr_ttl_seconds')
                            <div class="invalid-feedback">{{ $message }}</div>
                        @enderror
                    </div>

                    <div class="col-12">
                        <label class="form-label small fw-medium">Phương thức điểm danh</label>
                        <div class="row g-2">
                            @foreach ($methodOptions as $method)
                                <div class="col-6 col-md-3">
                                    <div class="form-check">
                                        <input class="form-check-input" type="checkbox"
                                               name="allowed_methods[]" value="{{ $method }}"
                                               id="method_{{ $method }}"
                                               @checked(in_array($method, old('allowed_methods', $session?->allowed_methods ?? ['qr', 'manual']), true))>
                                        <label class="form-check-label small" for="method_{{ $method }}">
                                            {{ \App\Http\Controllers\Web\Organization\AttendanceMethodController::methodLabel($method) }}
                                        </label>
                                    </div>
                                </div>
                            @endforeach
                        </div>
                        @error('allowed_methods')
                            <div class="text-danger small mt-1">{{ $message }}</div>
                        @enderror
                        <div class="form-text">
                            Chỉ cần tick các phương thức được phép. Hệ thống tự suy ra
                            yêu cầu khuôn mặt / vị trí GPS từ danh sách này.
                        </div>
                    </div>
                </div>
            </div>
        </div>

        {{-- ---------------- Danh sách tham gia (đa lớp) ---------------- --}}
        <div class="sap-card mt-3">
            <div class="sap-card-header d-flex flex-wrap justify-content-between align-items-center gap-2">
                <h2 class="sap-card-title mb-0">
                    <i class="bi bi-people me-1"></i>Danh sách tham gia
                </h2>
                <span class="badge text-bg-light border" id="sap-roster-count">
                    Đã chọn: {{ count($selectedParticipants ?? []) }} sinh viên
                </span>
            </div>

            <div class="sap-card-body">
                <p class="small text-muted">
                    Chọn <strong>nhiều lớp</strong> → hệ thống gom sinh viên của tất cả
                    các lớp đó. Sinh viên học ở nhiều lớp sẽ được tính
                    <strong>một lần duy nhất</strong>.
                </p>

                <div class="row g-3">
                    <div class="col-12 col-md-5">
                        <label class="form-label small fw-medium" for="sap-roster-classes">
                            Lớp tham gia
                        </label>

                        @if ($rosterClasses->isEmpty())
                            <div class="alert alert-light border small mb-0">
                                Bạn không có lớp nào trong phạm vi được phép.
                            </div>
                        @else
                            <div class="border rounded p-2" style="max-height: 260px; overflow-y: auto;">
                                @foreach ($rosterClasses as $rosterClass)
                                    <div class="form-check">
                                        <input class="form-check-input roster-class-checkbox"
                                               type="checkbox" value="{{ $rosterClass->getKey() }}"
                                               id="roster-class-{{ $rosterClass->getKey() }}">
                                        <label class="form-check-label small"
                                               for="roster-class-{{ $rosterClass->getKey() }}">
                                            {{ $rosterClass->name }}
                                            @if ($rosterClass->code)
                                                <span class="text-muted">({{ $rosterClass->code }})</span>
                                            @endif
                                        </label>
                                    </div>
                                @endforeach
                            </div>
                        @endif

                        <div class="mt-2">
                            <input type="search" class="form-control form-control-sm"
                                   id="sap-roster-search" placeholder="Tìm sinh viên theo tên hoặc mã…">
                        </div>
                    </div>

                    <div class="col-12 col-md-7">
                        <label class="form-label small fw-medium">
                            Sinh viên tham gia
                        </label>

                        <div class="border rounded p-2" id="sap-roster-list"
                             style="max-height: 300px; overflow-y: auto;">
                            <p class="text-muted small mb-0" id="sap-roster-empty">
                                Chọn ít nhất một lớp để xem danh sách sinh viên.
                            </p>
                        </div>

                        <div class="d-flex gap-2 mt-2">
                            <button type="button" class="btn btn-sm btn-outline-secondary"
                                    id="sap-roster-select-all">
                                <i class="bi bi-check2-all me-1"></i>Chọn tất cả
                            </button>
                            <button type="button" class="btn btn-sm btn-outline-secondary"
                                    id="sap-roster-clear">
                                <i class="bi bi-x-circle me-1"></i>Bỏ chọn
                            </button>
                        </div>
                    </div>
                </div>

                {{-- Input ẩn chứa danh sách id sinh viên đã chọn --}}
                <div id="sap-roster-inputs">
                    @foreach (($selectedParticipants ?? []) as $selectedMemberId)
                        <input type="hidden" name="participant_ids[]" value="{{ $selectedMemberId }}">
                    @endforeach
                </div>
            </div>
        </div>
    </div>

    {{-- ---------------- Vị trí điểm danh (bản đồ) ---------------- --}}
    <div class="col-12 col-xl-5">
        <div class="sap-card">
            <div class="sap-card-header d-flex flex-wrap justify-content-between align-items-center gap-2">
                <h2 class="sap-card-title mb-0">
                    <i class="bi bi-map me-1"></i>Vị trí điểm danh
                </h2>
                <span class="badge text-bg-light border" id="sap-session-map-status">
                    Chưa đặt vị trí
                </span>
            </div>

            <div class="sap-card-body">
                <geo-map id="sap-session-map"
                         mode="picker"
                         height="380px"
                         center-lat="{{ old('gps_latitude', $session?->gps_latitude) ?? $fences->first()?->latitude ?? 10.8231 }}"
                         center-lon="{{ old('gps_longitude', $session?->gps_longitude) ?? $fences->first()?->longitude ?? 106.6297 }}"
                         fences="{{ $sessionFencesJson }}"></geo-map>

                <p class="small text-muted mt-2 mb-0">
                    <i class="bi bi-cursor me-1"></i>
                    Bấm trên bản đồ để đặt tâm vùng điểm danh riêng cho phiên này.
                    Kéo marker để tinh chỉnh.
                </p>

                <div class="mt-3">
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

                <div class="d-flex flex-wrap gap-2 mt-3">
                    <button class="btn btn-sm btn-outline-primary" type="button" id="sap-session-current">
                        <i class="bi bi-crosshair me-1"></i>Dùng vị trí hiện tại
                    </button>

                    @if ($fences->isNotEmpty())
                        <button class="btn btn-sm btn-outline-secondary" type="button" id="sap-session-use-fence">
                            <i class="bi bi-geo-alt me-1"></i>Dùng vị trí đã cấu hình
                        </button>
                    @endif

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

                <div class="alert alert-light border small mt-3 mb-0">
                    <i class="bi bi-info-circle me-1"></i>
                    Nếu phiên <strong>không có toạ độ</strong>, thành viên sẽ được điểm danh
                    theo <strong>vị trí điểm danh đã cấu hình</strong> của tổ chức.
                </div>
            </div>
        </div>
    </div>
</div>

<div class="d-flex flex-wrap gap-2 mt-4">
    <button type="submit" class="btn btn-primary">
        <i class="bi bi-check-lg me-1"></i>{{ ($session && $session->exists) ? 'Lưu thay đổi' : 'Tạo phiên' }}
    </button>

    @if ($isModal ?? false)
        <button type="button" class="btn btn-outline-secondary" data-bs-dismiss="modal">Huỷ</button>
    @else
        <a href="{{ route('organization.attendance.sessions.index') }}" class="btn btn-outline-secondary">Huỷ</a>
    @endif

    @unless ($session && $session->exists)
        <div class="form-check ms-2 align-self-center">
            <input class="form-check-input" type="checkbox" name="start_now" value="1"
                   id="start_now" @checked(old('start_now'))>
            <label class="form-check-label small" for="start_now">
                <i class="bi bi-play-circle me-1"></i>Tạo &amp; mở phiên ngay
            </label>
        </div>
    @endunless
</div>

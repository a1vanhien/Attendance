@extends('layouts.app')

@section('title', 'Thông báo nền tảng')

@section('content')
    <div class="d-flex flex-wrap justify-content-between align-items-center gap-2 mb-4">
        <div>
            <h1 class="h4 mb-1 fw-semibold">Thông báo nền tảng</h1>
            <p class="text-muted small mb-0">Gửi thông báo tới toàn hệ thống hoặc từng tổ chức.</p>
        </div>
        <button class="btn btn-outline-primary btn-sm" data-bs-toggle="modal" data-bs-target="#broadcastModal">
            <i class="bi bi-broadcast"></i> Phát tới tổ chức
        </button>
        <button class="btn btn-primary btn-sm" data-bs-toggle="modal" data-bs-target="#notificationModal">
            <i class="bi bi-megaphone"></i> Phát thông báo
        </button>
    </div>

    <div class="sap-card">
        <div class="table-responsive">
            <table class="table table-hover align-middle mb-0">
                <thead class="table-light">
                    <tr>
                        <th>Tiêu đề</th>
                        <th>Nội dung</th>
                        <th>Mức độ</th>
                        <th>Đối tượng</th>
                        <th>Trạng thái</th>
                        <th>Thời gian</th>
                        <th class="text-end">Thao tác</th>
                    </tr>
                </thead>
                <tbody>
                    @forelse ($notifications as $notification)
                        <tr>
                            <td class="fw-medium">{{ $notification->title }}</td>
                            <td class="text-muted small">{{ \Illuminate\Support\Str::limit($notification->body, 80) }}</td>
                            <td>
                                @php
                                    $tone = match ($notification->severity) {
                                        'critical' => 'text-bg-danger',
                                        'warning' => 'text-bg-warning',
                                        default => 'text-bg-info',
                                    };
                                @endphp
                                <span class="badge {{ $tone }}">{{ ucfirst($notification->severity) }}</span>
                            </td>
                            <td class="small">{{ $notification->audience }}</td>
                            <td>
                                <span class="badge {{ $notification->status === 'published' ? 'text-bg-success' : 'text-bg-secondary' }}">
                                    {{ ucfirst($notification->status) }}
                                </span>
                            </td>
                            <td class="text-muted small">{{ $notification->published_at?->format('d/m/Y H:i') }}</td>
                            <td class="text-end">
                                <x-action-menu id="platform-notification-{{ $notification->id }}">
                                    @if ($notification->status !== 'archived')
                                        <form method="POST" action="{{ route('platform.notifications.archive', $notification) }}">
                                            @csrf
                                            <button class="dropdown-item" type="submit">
                                                <i class="bi bi-archive me-2"></i>Lưu trữ
                                            </button>
                                        </form>
                                    @endif
                                </x-action-menu>
                            </td>
                        </tr>
                    @empty
                        <tr>
                            <td colspan="7" class="p-0 border-0">
                                <x-empty-state :message="'Chưa có thông báo nào.'" icon="bi-megaphone" :colspan="7" />
                            </td>
                        </tr>
                    @endforelse
                </tbody>
            </table>
        </div>

        @if ($notifications instanceof \Illuminate\Contracts\Pagination\LengthAwarePaginator && $notifications->hasPages())
            @if ($notifications instanceof \Illuminate\Contracts\Pagination\LengthAwarePaginator)
                <div class="sap-card-body border-top">{{ $notifications->links() }}</div>
            @endif
        @endif
    </div>

    {{-- Modal phát thông báo --}}
    <div class="modal fade" id="notificationModal" tabindex="-1" aria-hidden="true">
        <div class="modal-dialog">
            <form class="modal-content" method="POST" action="{{ route('platform.notifications.store') }}">
                @csrf
                <div class="modal-header">
                    <h2 class="modal-title fs-5">Phát thông báo</h2>
                    <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
                </div>

                <div class="modal-body">
                    <div class="mb-3">
                        <label class="form-label small">Tiêu đề <span class="text-danger">*</span></label>
                        <input type="text" name="title" class="form-control form-control-sm" required maxlength="200">
                    </div>

                    <div class="mb-3">
                        <label class="form-label small">Nội dung <span class="text-danger">*</span></label>
                        <textarea name="body" rows="4" class="form-control form-control-sm" required></textarea>
                    </div>

                    <div class="row g-3">
                        <div class="col-6">
                            <label class="form-label small">Mức độ</label>
                            <select name="severity" class="form-select form-select-sm">
                                <option value="info">Thông tin</option>
                                <option value="warning">Cảnh báo</option>
                                <option value="critical">Khẩn cấp</option>
                            </select>
                        </div>
                        <div class="col-6">
                            <label class="form-label small">Đối tượng</label>
                            <input type="text" name="audience" value="all" class="form-control form-control-sm"
                                   placeholder="all / university / school...">
                        </div>
                    </div>
                </div>

                <div class="modal-footer">
                    <button type="button" class="btn btn-sm btn-light" data-bs-dismiss="modal">Hủy</button>
                    <button type="submit" class="btn btn-sm btn-primary">Phát</button>
                </div>
            </form>
        </div>
    </div>

    {{-- Modal phát thông báo tới nhóm tổ chức (GĐ8 — 8.7) --}}
    <div class="modal fade" id="broadcastModal" tabindex="-1" aria-hidden="true">
        <div class="modal-dialog modal-lg">
            <form class="modal-content" method="POST" action="{{ route('platform.notifications.broadcast') }}">
                @csrf
                <div class="modal-header">
                    <h2 class="modal-title fs-5">Phát thông báo tới tổ chức</h2>
                    <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
                </div>

                <div class="modal-body">
                    <div class="mb-3">
                        <label class="form-label small">Tiêu đề <span class="text-danger">*</span></label>
                        <input type="text" name="title" class="form-control form-control-sm" required maxlength="200">
                    </div>

                    <div class="mb-3">
                        <label class="form-label small">Nội dung <span class="text-danger">*</span></label>
                        <textarea name="body" rows="4" class="form-control form-control-sm" required></textarea>
                    </div>

                    <div class="row g-3">
                        <div class="col-12 col-md-4">
                            <label class="form-label small">Mức độ</label>
                            <select name="severity" class="form-select form-select-sm">
                                <option value="info">Thông tin</option>
                                <option value="warning">Cảnh báo</option>
                                <option value="critical">Khẩn cấp</option>
                            </select>
                        </div>

                        <div class="col-12 col-md-8">
                            <label class="form-label small">Tổ chức nhận <span class="text-danger">*</span></label>
                            <select name="organization_ids[]" class="form-select form-select-sm" multiple size="6" required>
                                @foreach ($organizations as $org)
                                    <option value="{{ $org->id }}">{{ $org->name }} ({{ $org->slug }})</option>
                                @endforeach
                            </select>
                            <div class="form-text">Giữ Ctrl / Cmd để chọn nhiều tổ chức.</div>
                        </div>
                    </div>

                    <div class="mt-3">
                        <label class="form-label small">Giới hạn theo vai trò (không chọn = mọi thành viên)</label>
                        <div class="d-flex flex-wrap gap-3">
                            @foreach (['org-owner' => 'Chủ tổ chức', 'org-admin' => 'Quản trị viên', 'instructor' => 'Giảng viên', 'staff' => 'Nhân viên', 'student' => 'Sinh viên'] as $slug => $label)
                                <div class="form-check">
                                    <input class="form-check-input" type="checkbox" name="roles[]" value="{{ $slug }}"
                                           id="role_{{ $slug }}">
                                    <label class="form-check-label small" for="role_{{ $slug }}">{{ $label }}</label>
                                </div>
                            @endforeach
                        </div>
                    </div>
                </div>

                <div class="modal-footer">
                    <button type="button" class="btn btn-sm btn-light" data-bs-dismiss="modal">Hủy</button>
                    <button type="submit" class="btn btn-sm btn-primary">Gửi tới nhóm</button>
                </div>
            </form>
        </div>
    </div>
@endsection

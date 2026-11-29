@extends('layouts.app')

@section('title', 'Gói dịch vụ')

@section('content')
    <div class="d-flex flex-wrap justify-content-between align-items-center gap-2 mb-4">
        <div>
            <h1 class="h4 mb-1 fw-semibold">Gói dịch vụ</h1>
            <p class="text-muted small mb-0">Cấu hình hạn mức và tính năng cho từng gói thuê bao.</p>
        </div>
        <button class="btn btn-primary btn-sm" data-bs-toggle="modal" data-bs-target="#planModal">
            <i class="bi bi-plus-lg"></i> Thêm gói
        </button>
    </div>

    <div class="row g-3">
        @forelse ($plans as $plan)
            <div class="col-12 col-md-6 col-xl-4">
                <div class="sap-card h-100 {{ $plan->is_active ? '' : 'opacity-75' }}">
                    <div class="sap-card-header">
                        <div>
                            <h2 class="sap-card-title">{{ $plan->name }}</h2>
                            <small class="text-muted">{{ strtoupper($plan->code) }}</small>
                        </div>
                        <span class="badge {{ $plan->is_active ? 'text-bg-success' : 'text-bg-secondary' }}">
                            {{ $plan->is_active ? 'Đang bán' : 'Ngừng bán' }}
                        </span>
                    </div>

                    <div class="sap-card-body">
                        <div class="d-flex align-items-baseline gap-1 mb-3">
                            <span class="fs-3 fw-bold">{{ number_format((float) $plan->price, 0, ',', '.') }}</span>
                            <span class="text-muted small">{{ $plan->currency }}</span>
                            <span class="text-muted small">/ {{ $plan->billing_period }}</span>
                        </div>

                        <p class="text-muted small">{{ $plan->description ?: 'Chưa có mô tả.' }}</p>

                        <dl class="row small mb-0">
                            <dt class="col-6 text-muted fw-normal">Thời hạn</dt>
                            <dd class="col-6">{{ $plan->duration_days }} ngày</dd>

                            <dt class="col-6 text-muted fw-normal">Tối đa thành viên</dt>
                            <dd class="col-6">{{ $plan->max_members ?? 'Không giới hạn' }}</dd>

                            <dt class="col-6 text-muted fw-normal">Phiên điểm danh/tháng</dt>
                            <dd class="col-6">{{ $plan->max_sessions_per_month ?? 'Không giới hạn' }}</dd>

                            <dt class="col-6 text-muted fw-normal">Lượt điểm danh/tháng</dt>
                            <dd class="col-6">{{ $plan->max_attempts_per_month ?? 'Không giới hạn' }}</dd>

                            <dt class="col-6 text-muted fw-normal">Lượt nhận diện AI/tháng</dt>
                            <dd class="col-6">{{ $plan->max_ai_recognitions_per_month ?? 'Không giới hạn' }}</dd>
                        </dl>

                        @if ($plan->features_json)
                            <ul class="list-unstyled small mt-3 mb-0">
                                @foreach ($plan->features_json as $feature)
                                    <li><i class="bi bi-check-circle text-success me-1"></i>{{ $feature }}</li>
                                @endforeach
                            </ul>
                        @endif
                    </div>

                    <div class="sap-card-body border-top d-flex gap-2">
                        <form method="POST" action="{{ route('platform.plans.toggle', $plan) }}" class="flex-grow-1">
                            @csrf
                            <button class="btn btn-sm btn-outline-secondary w-100" type="submit">
                                {{ $plan->is_active ? 'Ngừng bán' : 'Kích hoạt' }}
                            </button>
                        </form>
                    </div>
                </div>
            </div>
        @empty
            <div class="col-12">
                <div class="sap-card">
                    <div class="sap-card-body text-center text-muted py-5">
                        Chưa có gói dịch vụ nào. Hãy tạo gói đầu tiên.
                    </div>
                </div>
            </div>
        @endforelse
    </div>

    {{-- Modal thêm gói --}}
    <div class="modal fade" id="planModal" tabindex="-1" aria-hidden="true">
        <div class="modal-dialog modal-lg">
            <form class="modal-content" method="POST" action="{{ route('platform.plans.store') }}">
                @csrf
                <div class="modal-header">
                    <h2 class="modal-title fs-5">Thêm gói dịch vụ</h2>
                    <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
                </div>

                <div class="modal-body">
                    <div class="row g-3">
                        <div class="col-md-4">
                            <label class="form-label small">Mã gói <span class="text-danger">*</span></label>
                            <input type="text" name="code" class="form-control form-control-sm" required
                                   placeholder="enterprise">
                        </div>
                        <div class="col-md-8">
                            <label class="form-label small">Tên gói <span class="text-danger">*</span></label>
                            <input type="text" name="name" class="form-control form-control-sm" required
                                   placeholder="Gói Doanh nghiệp">
                        </div>

                        <div class="col-12">
                            <label class="form-label small">Mô tả</label>
                            <textarea name="description" rows="2"
                                      class="form-control form-control-sm"></textarea>
                        </div>

                        <div class="col-md-4">
                            <label class="form-label small">Giá <span class="text-danger">*</span></label>
                            <input type="number" step="0.01" min="0" name="price" value="0"
                                   class="form-control form-control-sm" required>
                        </div>
                        <div class="col-md-4">
                            <label class="form-label small">Tiền tệ</label>
                            <input type="text" name="currency" value="VND" maxlength="3"
                                   class="form-control form-control-sm" required>
                        </div>
                        <div class="col-md-4">
                            <label class="form-label small">Kỳ thanh toán</label>
                            <select name="billing_period" class="form-select form-select-sm">
                                <option value="monthly">Tháng</option>
                                <option value="quarterly">Quý</option>
                                <option value="yearly" selected>Năm</option>
                                <option value="lifetime">Trọn đời</option>
                            </select>
                        </div>

                        <div class="col-md-4">
                            <label class="form-label small">Thời hạn (ngày)</label>
                            <input type="number" min="1" name="duration_days" value="365"
                                   class="form-control form-control-sm" required>
                        </div>
                        <div class="col-md-4">
                            <label class="form-label small">Tối đa thành viên</label>
                            <input type="number" min="0" name="max_members"
                                   class="form-control form-control-sm" placeholder="Không giới hạn">
                        </div>
                        <div class="col-md-4">
                            <label class="form-label small">Phiên điểm danh/tháng</label>
                            <input type="number" min="0" name="max_sessions_per_month"
                                   class="form-control form-control-sm" placeholder="Không giới hạn">
                        </div>

                        <div class="col-md-6">
                            <label class="form-label small">Lượt điểm danh/tháng</label>
                            <input type="number" min="0" name="max_attempts_per_month"
                                   class="form-control form-control-sm" placeholder="Không giới hạn">
                        </div>

                        <div class="col-md-6">
                            <label class="form-label small">Lượt nhận diện AI/tháng</label>
                            <input type="number" min="0" name="max_ai_recognitions_per_month"
                                   class="form-control form-control-sm" placeholder="Không giới hạn">
                        </div>

                        <div class="col-md-6 d-flex align-items-end">
                            <div class="form-check">
                                <input type="checkbox" name="is_active" value="1" checked
                                       class="form-check-input" id="planActive">
                                <label class="form-check-label small" for="planActive">Đang bán</label>
                            </div>
                        </div>
                    </div>
                </div>

                <div class="modal-footer">
                    <button type="button" class="btn btn-sm btn-light" data-bs-dismiss="modal">Hủy</button>
                    <button type="submit" class="btn btn-sm btn-primary">Tạo gói</button>
                </div>
            </form>
        </div>
    </div>
@endsection

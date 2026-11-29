@extends('layouts.app')

@section('title', 'Import thành viên')

@section('content')
    <div class="d-flex flex-wrap justify-content-between align-items-center gap-2 mb-4">
        <div>
            <h1 class="h4 mb-1 fw-semibold">Cấp tài khoản tự động</h1>
            <p class="text-muted small mb-0">
                Tải danh sách {{ $vertical->studentLabel ?? 'học sinh' }} / {{ $vertical->teacherLabel ?? 'giáo viên' }}
                của <strong>{{ $organization->name }}</strong> — hệ thống tự tạo tài khoản với
                mật khẩu là ngày sinh (<code>ddmmyyyy</code>).
            </p>
        </div>
    </div>

    <div class="row g-3">
        <div class="col-12 col-lg-7">
            <div class="sap-card">
                <div class="sap-card-header">
                    <h2 class="sap-card-title">Tải file danh sách</h2>
                </div>

                <div class="sap-card-body">
                    <form method="POST" action="{{ route('organization.members.import.store') }}" enctype="multipart/form-data">
                        @csrf

                        <div class="mb-3">
                            <label for="file" class="form-label small fw-medium">
                                File danh sách <span class="text-danger">*</span>
                            </label>
                            <input type="file" name="file" id="file"
                                   accept=".csv,text/csv,.xlsx,application/vnd.openxmlformats-officedocument.spreadsheetml.sheet"
                                   class="form-control @error('file') is-invalid @enderror" required>
                            @error('file')
                                <div class="invalid-feedback">{{ $message }}</div>
                            @enderror
                            <small class="text-muted">
                                Chấp nhận CSV hoặc XLSX (tối đa 5 MB), phân cách bằng dấu phẩy hoặc dấu chấm phẩm.
                            </small>
                        </div>

                        <a href="{{ route('organization.members.import.template') }}" class="btn btn-outline-secondary btn-sm mb-3">
                            <i class="bi bi-download me-1"></i>Tải mẫu danh sách
                        </a>

                        <button type="submit" class="btn btn-primary">
                            <i class="bi bi-upload me-1"></i>Import
                        </button>
                    </form>
                </div>
            </div>
        </div>

        <div class="col-12 col-lg-5">
            <div class="sap-card">
                <div class="sap-card-header">
                    <h2 class="sap-card-title">Định dạng danh sách</h2>
                </div>
                <div class="sap-card-body">
                    <p class="small text-muted mb-2">
                        Dòng đầu tiên là tiêu đề cột. Cột <code>full_name</code> và <code>dob</code> là bắt buộc —
                        mật khẩu đăng nhập được sinh từ ngày sinh (<code>ddmmyyyy</code>).
                    </p>

                    <div class="table-responsive mb-3">
                        <table class="table table-sm small mb-0">
                            <thead class="table-light">
                                <tr><th>Cột</th><th>Bắt buộc</th><th>Mô tả</th></tr>
                            </thead>
                            <tbody>
                                <tr><td><code>full_name</code></td><td>Có</td><td>Họ và tên</td></tr>
                                <tr><td><code>dob</code></td><td>Có</td><td>Ngày sinh (dd/mm/yyyy) — dùng làm mật khẩu ban đầu</td></tr>
                                <tr><td><code>member_code</code></td><td>Không</td><td>Mã thành viên (tự sinh nếu bỏ trống)</td></tr>
                                <tr><td><code>email</code></td><td>Không</td><td>Email đăng nhập (duy nhất toàn hệ thống)</td></tr>
                                <tr><td><code>phone</code></td><td>Không</td><td>Số điện thoại</td></tr>
                                <tr><td><code>department_code</code></td><td>Không</td><td>Mã đơn vị (khớp bảng departments)</td></tr>
                                <tr><td><code>role</code></td><td>Không</td><td>Slug vai trò (org-owner, dept-head, instructor, student)</td></tr>
                                <tr><td><code>classes</code></td><td>Không</td><td>Mã {{ $vertical->classLabel ?? 'lớp' }} phụ trách, phân cách bằng dấu <code>|</code></td></tr>
                            </tbody>
                        </table>
                    </div>

                    <p class="small text-muted mb-2">Ví dụ:</p>
                    <pre class="small bg-light p-3 rounded mb-0"><code>{{ $templateCsv }}</code></pre>
                </div>
            </div>
        </div>
    </div>
@endsection

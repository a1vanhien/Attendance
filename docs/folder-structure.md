# Smart Attendance Platform — Cấu trúc thư mục

## 1. Tổng thể

```mermaid
flowchart TB
    ROOT["smart-attendance/"]
    BE["backend/ - Laravel"]
    AI["ai-service/ - FastAPI"]
    DOCS["docs/"]
    DOCKER["docker/"]
    ROOT --> BE
    ROOT --> AI
    ROOT --> DOCS
    ROOT --> DOCKER
```

## 2. `backend/` (Laravel 12 / PHP 8.3)

```mermaid
flowchart TB
    APP["app/"]
    ROUTES["routes/"]
    DB["database/"]
    RES["resources/"]
    CFG["config/"]
    APP --> CTX["Http/Controllers"]
    APP --> MOD["Models"]
    APP --> SVC["Services"]
    APP --> POL["Policies"]
    APP --> JOB["Jobs"]
    APP --> EVT["Events"]
    APP --> OBS["Observers"]
    APP --> REQ["Http/Requests"]
    APP --> RES["Http/Resources"]
    APP --> MW["Http/Middleware"]
    APP --> PROV["Providers"]
```

```text
backend/
├── app/
│   ├── Console/
│   │   ├── Commands/
│   │   │   ├── CloseExpiredSessionsCommand.php
│   │   │   ├── RefreshSubscriptionStatusCommand.php
│   │   │   ├── PurgeBiometricImagesCommand.php
│   │   │   ├── ReconcileUsageCountersCommand.php
│   │   │   └── PartitionActivityLogsCommand.php
│   │   └── Kernel.php
│   ├── Contexts/
│   │   ├── Platform/
│   │   │   ├── Http/Controllers/
│   │   │   ├── Http/Requests/
│   │   │   ├── Http/Resources/
│   │   │   ├── Models/
│   │   │   ├── Policies/
│   │   │   └── Services/
│   │   ├── Organization/
│   │   ├── Attendance/
│   │   ├── Biometric/
│   │   ├── Adjustment/
│   │   ├── Reporting/
│   │   └── Member/
│   ├── Models/
│   │   ├── BaseModel.php
│   │   ├── BaseTenantModel.php
│   │   ├── Concerns/
│   │   │   ├── BelongsToOrganization.php
│   │   │   ├── HasOrganizationScope.php
│   │   │   ├── Searchable.php
│   │   │   └── HasUlids.php
│   │   └── User.php
│   ├── Services/
│   │   ├── Ai/AiRecognitionClient.php
│   │   ├── Ai/AiServiceClient.php
│   │   ├── Attendance/AttendanceSessionService.php
│   │   ├── Attendance/QrTokenService.php
│   │   ├── Attendance/AttendanceCheckInService.php
│   │   ├── Attendance/ManualMarkService.php
│   │   ├── Biometric/FaceEnrollmentService.php
│   │   ├── Biometric/FaceVerificationService.php
│   │   ├── Location/GeoFenceService.php
│   │   ├── Tenant/TenantResolver.php
│   │   ├── Subscription/QuotaService.php
│   │   ├── Subscription/SubscriptionService.php
│   │   ├── Reporting/ReportService.php
│   │   └── Export/ExcelExportService.php
│   ├── Http/
│   │   ├── Controllers/
│   │   │   ├── Api/V1/
│   │   │   ├── Web/
│   │   │   │   ├── Platform/
│   │   │   │   ├── Organization/
│   │   │   │   ├── Attendance/
│   │   │   │   ├── Member/
│   │   │   │   └── Reporting/
│   │   ├── Middleware/
│   │   │   ├── EnsureTenantContext.php
│   │   │   ├── EnsureOrganizationActive.php
│   │   │   ├── CheckSubscriptionQuota.php
│   │   │   ├── CheckPermission.php
│   │   │   ├── VerifyQrSignature.php
│   │   │   └── ForceJsonResponse.php
│   │   ├── Requests/
│   │   ├── Resources/
│   │   └── Kernel.php
│   ├── Policies/
│   ├── Jobs/
│   │   ├── Attendance/CloseAttendanceSessionJob.php
│   │   ├── Biometric/ProcessFaceEnrollmentJob.php
│   │   ├── Export/GenerateAttendanceExportJob.php
│   │   ├── Notification/SendNotificationJob.php
│   │   └── Maintenance/
│   ├── Events/
│   │   ├── Attendance/RecordCheckedIn.php
│   │   ├── Attendance/SessionOpened.php
│   │   ├── Attendance/SessionClosed.php
│   │   ├── Biometric/FaceEnrolled.php
│   │   ├── Adjustment/AdjustmentRequested.php
│   │   └── Adjustment/AdjustmentReviewed.php
│   ├── Listeners/
│   ├── Observers/
│   ├── Notifications/
│   │   ├── Channel/DatabaseChannel.php
│   │   ├── Mail/
│   │   └── Templates/
│   ├── Exceptions/
│   │   ├── Handler.php
│   │   ├── QuotaExceededException.php
│   │   ├── SubscriptionExpiredException.php
│   │   └── TenantMismatchException.php
│   ├── Support/
│   │   ├── Helpers/
│   │   ├── Traits/
│   │   └── Contracts/
│   └── Providers/
├── routes/
│   ├── web.php
│   ├── api.php
│   ├── channels.php
│   ├── console.php
│   └── platform.php
├── resources/
│   ├── views/
│   │   ├── layouts/
│   │   │   ├── app.blade.php
│   │   │   ├── sidebar.blade.php
│   │   │   ├── header.blade.php
│   │   │   └── auth.blade.php
│   │   ├── components/
│   │   │   ├── ui/          # button, card, table, badge, modal, toast
│   │   │   ├── charts/
│   │   │   └── forms/
│   │   ├── platform/
│   │   ├── organization/
│   │   ├── attendance/
│   │   ├── member/
│   │   ├── reporting/
│   │   ├── auth/
│   │   └── errors/
│   ├── js/
│   │   ├── app.js
│   │   ├── bootstrap.js
│   │   ├── axios.js
│   │   ├── charts.js         # Chart.js wrapper
│   │   ├── realtime.js       # Reverb client
│   │   ├── qr-scanner.js     # jsQR + BarcodeDetector
│   │   ├── face-capture.js   # getUserMedia + liveness frames
│   │   ├── geolocation.js
│   │   └── attendance.js
│   ├── css/app.css
│   └── lang/
│       ├── vi/
│       └── en/
├── database/
│   ├── migrations/
│   ├── seeders/
│   │   ├── PermissionSeeder.php
│   │   ├── PlanSeeder.php
│   │   ├── SystemRoleSeeder.php
│   │   └── DemoSeeder.php
│   └── factories/
├── config/
│   ├── attendance.php
│   ├── biometric.php
│   ├── ai_service.php
│   ├── tenant.php
│   ├── subscription.php
│   └── platform.php
├── tests/
│   ├── Feature/
│   │   ├── TenantIsolationTest.php
│   │   ├── QrTokenTest.php
│   │   ├── AttendanceCheckInTest.php
│   │   ├── GeofenceTest.php
│   │   ├── AdjustmentRequestTest.php
│   │   ├── QuotaTest.php
│   │   └── AuthorizationTest.php
│   ├── Unit/
│   │   ├── GeoFenceServiceTest.php
│   │   ├── QuotaServiceTest.php
│   │   └── QrSignatureTest.php
│   └── Pest.php
├── public/
├── storage/
│   ├── app/
│   │   ├── private/face/     # ảnh sinh trắc học (mã hóa, TTL 30 ngày)
│   │   ├── exports/
│   │   └── receipts/
├── composer.json
├── package.json
├── Dockerfile
└── .env.example
```

### 2.1. Quy ước tổ chức code

1. **Contexts** thay vì `app/Domain` phẳng — mỗi nghiệp vụ một thư mục, tránh file bão hòa `app/`.
2. **Controller mỏng**: chỉ validate, gọi `Service`, trả `Resource`.
3. **Service chứa logic nghiệp vụ**: dùng cho cả web và API → một nguồn sự thật.
4. **Policy kiểm tra quyền và phạm vi dữ liệu**, không chỉ `can()`.
5. **Không gọi `DB::` trực tiếp trong controller**; repository qua Eloquent model + scope.
6. **Tên bảng số nhiều, cột snake_case, PK tên `id`, FK `<singular>_id`**.

## 3. `ai-service/` (Python FastAPI)

```mermaid
flowchart TB
    API["app/api/"]
    REC["app/recognition/"]
    LIVE["app/liveness/"]
    COM["app/common/"]
    API --> REC
    API --> LIVE
    REC --> COM
    LIVE --> COM
```

```text
ai-service/
├── app/
│   ├── main.py                  # FastAPI app, CORS nội bộ, service token middleware
│   ├── config.py                # Settings (pydantic-settings)
│   ├── api/
│   │   ├── deps.py              # xác thực X-Service-Token
│   │   ├── health.py
│   │   └── v1/
│   │       ├── enroll.py
│   │       ├── recognize.py
│   │       ├── liveness.py
│   │       └── verify.py
│   ├── recognition/
│   │   ├── detector.py          # InsightFace app/analysis
│   │   ├── embedder.py          # trích xuất vector
│   │   ├── matcher.py           # cosine similarity, top-k
│   │   └── quality.py           # chấm chất lượng ảnh, blur, lighting
│   ├── liveness/
│   │   ├── blink.py             # phát hiện chớm mắt
│   │   ├── motion.py            # chuyển động đầu / micro-movement
│   │   ├── replay.py            # hash frame, cache chống video phát lại
│   │   └── pipeline.py          # điều phối kiểm tra liveness
│   ├── common/
│   │   ├── security.py          # service token, rate limit
│   │   ├── logging.py           # log JSON, không ghi ảnh
│   │   ├── schemas.py           # Pydantic models
│   │   └── errors.py
│   ├── storage/
│   │   └── feature_store.py     # tùy chọn: cache template trong Redis/Postgres
│   ├── models/                  # trọng số insightface (không commit)
│   └── tests/
├── scripts/
│   ├── download_models.py
│   └── bench.py
├── requirements.txt
├── requirements-dev.txt
├── Dockerfile
├── pyproject.toml
└── .env.example
```

### 3.1. Quy ước AI service

1. **Không truy cập DB trực tiếp** — chỉ nhận payload từ Laravel.
2. **Không ghi ảnh gốc vào log**; chỉ log hash + metadata.
3. **Model nạp lazy, cache 1 instance** trong suốt vòng đời process.
4. **Trả kết quả kèm `model_name` + `version`** để truy vết.
5. **Timeout mặc định 5s**; Laravel fallback sang phương thức khác khi timeout.

## 4. `docs/`

```text
docs/
├── README.md            # mục lục, cách đọc tài liệu
├── requirements.md      # nghiệp vụ, phân hệ, non-functional
├── architecture.md      # kiến trúc, quyết định kỹ thuật, module
├── database.md          # schema, ERD, index, toàn vẹn dữ liệu
├── authorization.md     # RBAC, ma trận quyền, phạm vi dữ liệu
├── api.md               # hợp đồng API, error codes, rate limit
├── folder-structure.md  # (file này) cấu trúc thư mục
├── roadmap.md           # kế hoạch triển khai theo giai đoạn
├── threat-model.md      # mô hình đe doạ và biện pháp
├── ai-service.md        # thiết kế InsightFace + liveness
└── data-retention.md    # chính sách lưu giữ và xóa dữ liệu
```

## 5. `docker/`

```text
docker/
├── docker-compose.yml          # dev: web, ai, mysql, redis, reverb, worker, scheduler
├── docker-compose.prod.yml     # prod
├── nginx/
│   ├── nginx.conf
│   └── sites/
│       ├── app.conf
│       └── api.conf
├── php/
│   └── Dockerfile
├── ai/
│   └── Dockerfile
└── mysql/
    ├── my.cnf
    └── init/01-charset.sql
```

## 6. Cấu trúc thư mục gốc

```text
smart-attendance/
├── backend/
├── ai-service/
├── docs/
├── docker/
├── .github/workflows/          # CI: test, lint, build
├── .editorconfig
├── .gitignore
├── LICENSE
└── README.md
```

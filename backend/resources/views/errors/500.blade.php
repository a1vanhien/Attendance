<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Lỗi hệ thống — {{ config('app.name') }}</title>

    <style>
        body {
            margin: 0;
            min-height: 100vh;
            display: flex;
            align-items: center;
            justify-content: center;
            background: #f1f5f9;
            color: #0f172a;
            font-family: system-ui, -apple-system, "Segoe UI", sans-serif;
        }

        .sap-error {
            max-width: 480px;
            margin: 2rem;
            padding: 2.5rem;
            background: #fff;
            border: 1px solid #e2e8f0;
            border-radius: .75rem;
            text-align: center;
            box-shadow: 0 10px 30px rgba(15, 23, 42, .06);
        }

        .sap-error i {
            font-size: 2.75rem;
            color: #dc2626;
        }

        .sap-error h1 {
            font-size: 1.25rem;
            font-weight: 600;
            margin: 1rem 0 .5rem;
        }

        .sap-error p {
            color: #64748b;
            font-size: .875rem;
            margin: 0 0 1.25rem;
        }

        .sap-error code {
            display: inline-block;
            padding: .25rem .5rem;
            background: #f1f5f9;
            border-radius: .375rem;
            font-size: .75rem;
            color: #334155;
        }

        .sap-error a {
            display: inline-block;
            padding: .5rem 1rem;
            background: #1d4ed8;
            color: #fff;
            border-radius: .375rem;
            text-decoration: none;
            font-size: .875rem;
        }
    </style>
</head>
<body>
    <div class="sap-error">
        <i class="bi bi-exclamation-octagon"></i>

        <h1>Đã xảy ra lỗi không mong muốn</h1>

        <p>
            Hệ thống đã ghi nhận sự cố. Vui lòng thử lại sau hoặc liên hệ quản trị viên
            nền tảng nếu tình trạng này tiếp tục xảy ra.
        </p>

        <p class="mb-3">
            Mã tra cứu: <code>{{ $reference ?? '—' }}</code>
        </p>

        <a href="{{ route('home') }}">Về trang chủ</a>
    </div>
</body>
</html>

<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Lỗi hệ thống — {{ config('app.name') }}</title>
    <link rel="icon" type="image/svg+xml" href="{{ asset('favicon.svg') }}">
    <link rel="icon" type="image/png" sizes="192x192" href="{{ asset('pwa/icon-192.png') }}">

    <style>
        :root {
            --sap-teal-900: #0b3d2e;
            --sap-teal-800: #10513c;
            --sap-teal-600: #1d906f;
            --sap-teal-500: #26a77f;
            --sap-teal-400: #45c196;
            --sap-brand-gradient:
                linear-gradient(135deg, var(--sap-teal-600) 0%, var(--sap-teal-500) 55%, var(--sap-teal-400) 100%);
        }

        body {
            margin: 0;
            min-height: 100vh;
            display: flex;
            align-items: center;
            justify-content: center;
            /* Nền TEAL — đồng bộ với trang chủ & trang đăng nhập. */
            background:
                radial-gradient(900px 480px at 15% -10%, rgba(69, 193, 150, .30), transparent 60%),
                linear-gradient(160deg, var(--sap-teal-900) 0%, var(--sap-teal-800) 55%, #0a2f24 100%);
            color: #fff;
            font-family: system-ui, -apple-system, "Segoe UI", sans-serif;
            position: relative;
        }

        /* Hoa văn dot grid phủ trang lỗi — cùng hệ với toàn bộ hệ thống. */
        body::before {
            content: '';
            position: fixed;
            inset: 0;
            z-index: 0;
            pointer-events: none;
            background-image:
                radial-gradient(rgba(255, 255, 255, .10) 1px, transparent 1px),
                radial-gradient(ellipse 80% 60% at 8% 0%, rgba(69, 193, 150, .22), transparent 60%),
                radial-gradient(ellipse 70% 55% at 95% 8%, rgba(37, 99, 235, .18), transparent 65%),
                radial-gradient(ellipse 90% 70% at 50% 100%, rgba(15, 23, 42, .40), transparent 70%);
            background-size:
                22px 22px,
                100% 100%,
                100% 100%,
                100% 100%;
            background-repeat: repeat, no-repeat, no-repeat, no-repeat;
        }

        .sap-error {
            position: relative;
            z-index: 1;
            max-width: 480px;
            margin: 2rem;
            padding: 2.5rem;
            background: #fff;
            border: 1px solid #e2e8f0;
            border-radius: 1rem;
            text-align: center;
            box-shadow: 0 24px 60px rgba(2, 6, 23, .35);
        }

        .sap-error-logo {
            position: absolute;
            top: 1.25rem;
            left: 1.5rem;
            width: 44px;
            height: 44px;
            border-radius: 1.1rem;
            background: var(--sap-brand-gradient);
            border: 1px solid rgba(255, 255, 255, .22);
            box-shadow: 0 6px 18px rgba(0, 0, 0, .28);
            overflow: hidden;
        }

        .sap-error-logo img {
            width: 100%;
            height: 100%;
            object-fit: contain;
            border-radius: inherit;
        }

        .sap-error i {
            font-size: 2.75rem;
            color: #dc2626;
        }

        .sap-error h1 {
            font-size: 1.25rem;
            font-weight: 600;
            margin: 1rem 0 .5rem;
            color: #0f172a;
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
            background: var(--sap-brand-gradient);
            color: #fff;
            border-radius: .5rem;
            text-decoration: none;
            font-size: .875rem;
        }
    </style>
</head>
<body>
    {{-- Logo ứng dụng — bấm vào → về trang chủ (đồng bộ mọi trang). --}}
    <a href="{{ route('home') }}" class="sap-error-logo"
       title="Về trang chủ" aria-label="Về trang chủ">
        <img src="{{ asset('images/app-mark-white-128.png') }}" alt="{{ config('app.name') }}">
    </a>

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

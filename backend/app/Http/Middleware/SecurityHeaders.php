<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Gắn HTTP security headers & Content Security Policy (GĐ8 — hạng mục 8.8).
 *
 * - `Content-Security-Policy` chặn việc chèn mã độc qua XSS.
 * - `X-Content-Type-Options: nosniff` chặn MIME sniffing.
 * - `X-Frame-Options: SAMEORIGIN` chặn clickjacking.
 * - `Referrer-Policy` giảm rò rỉ URL qua Referer.
 * - `Permissions-Policy` giới hạn quyền trình duyệt (geolocation/camera).
 * - `Strict-Transport-Security` khi chạy sau HTTPS.
 */
class SecurityHeaders
{
    public function handle(Request $request, Closure $next): Response
    {
        $response = $next($request);

        if (! config('security.headers.enabled', true)) {
            return $response;
        }

        // Không gắn header bảo mật cho response của API/JSON (không cần CSP).
        if ($response->getContent() !== false && ! $this->isHtml($response)) {
            return $response;
        }

        $headers = config('security.headers');

        $response->headers->set('X-Content-Type-Options', (string) $headers['x_content_type_options']);
        $response->headers->set('X-Frame-Options', (string) $headers['x_frame_options']);
        $response->headers->set('Referrer-Policy', (string) $headers['referrer_policy']);
        $response->headers->set('Permissions-Policy', (string) $headers['permissions_policy']);

        $hsts = (string) $headers['strict_transport_security'];

        if ($hsts !== '' && $request->isSecure()) {
            $response->headers->set('Strict-Transport-Security', $hsts);
        }

        if (config('security.headers.remove_server_header', true)) {
            $response->headers->remove('X-Powered-By');
        }

        $csp = $this->contentSecurityPolicy();

        if ($csp !== '') {
            $response->headers->set('Content-Security-Policy', $csp);
        }

        return $response;
    }

    /**
     * Dựng chuỗi CSP từ cấu hình.
     */
    protected function contentSecurityPolicy(): string
    {
        if (! config('security.csp.enabled', true)) {
            return '';
        }

        $csp = config('security.csp');

        $directives = [
            'default-src' => ["'self'"],
            'script-src' => $csp['script_src'],
            'style-src' => $csp['style_src'],
            'img-src' => $csp['img_src'],
            'connect-src' => $csp['connect_src'],
            'font-src' => $csp['font_src'],
            'frame-src' => $csp['frame_src'],
            'object-src' => $csp['object_src'],
            'base-uri' => $csp['base_uri'],
            'form-action' => $csp['form_action'],
            'frame-ancestors' => $csp['frame_ancestors'],
        ];

        $parts = [];

        foreach ($directives as $directive => $sources) {
            $sources = array_values(array_filter(
                (array) $sources,
                fn ($source): bool => is_string($source) && $source !== ''
            ));

            if ($sources === []) {
                continue;
            }

            $parts[] = $directive.' '.implode(' ', $sources);
        }

        return implode('; ', $parts);
    }

    /**
     * Response có phải HTML hay không.
     */
    protected function isHtml(Response $response): bool
    {
        $contentType = (string) $response->headers->get('Content-Type');

        return str_contains($contentType, 'text/html');
    }
}

<?php

namespace App\Http\Controllers\Web\Platform;

use App\Http\Controllers\Controller;
use App\Models\Payment;
use App\Services\Payment\PaymentGatewayConfigService;
use Illuminate\Contracts\View\View;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;

/**
 * Cài đặt cổng thanh toán (nền tảng) — Super Admin.
 *
 * Cho phép Super Admin bật/cấu hình MoMo & ZaloPay trực tiếp trên giao diện
 * web, thay vì phải sửa file `.env` rồi chạy `php artisan config:clear`.
 *
 * Thông tin bí mật (access token / secret key) được mã hóa bằng `Crypt`
 * trước khi ghi xuống DB — xem `PaymentGatewayConfig::setCredentials()`.
 */
class PaymentGatewayConfigController extends Controller
{
    /**
     * Danh sách trường cấu hình của từng cổng.
     *
     * @var array<string, array<int, array{key: string, label: string, type: string, secret: bool, required: bool, placeholder: string}>>
     */
    protected const FIELDS = [
        Payment::GATEWAY_MOMO => [
            [
                'key' => 'partner_code',
                'label' => 'Partner Code',
                'type' => 'text',
                'secret' => false,
                'required' => true,
                'placeholder' => 'MOMO_PARTNER_CODE',
            ],
            [
                'key' => 'access_token',
                'label' => 'Access Token',
                'type' => 'password',
                'secret' => true,
                'required' => true,
                'placeholder' => 'MOMO_ACCESS_TOKEN',
            ],
            [
                'key' => 'secret_key',
                'label' => 'Secret Key',
                'type' => 'password',
                'secret' => true,
                'required' => true,
                'placeholder' => 'MOMO_SECRET_KEY',
            ],
            [
                'key' => 'api_url',
                'label' => 'API URL',
                'type' => 'text',
                'secret' => false,
                'required' => false,
                'placeholder' => 'https://payment.momo.vn',
            ],
        ],
        Payment::GATEWAY_ZALOPAY => [
            [
                'key' => 'app_id',
                'label' => 'App ID',
                'type' => 'text',
                'secret' => false,
                'required' => true,
                'placeholder' => 'ZALOPAY_APP_ID',
            ],
            [
                'key' => 'app_secret',
                'label' => 'App Secret',
                'type' => 'password',
                'secret' => true,
                'required' => true,
                'placeholder' => 'ZALOPAY_APP_SECRET',
            ],
            [
                'key' => 'api_url',
                'label' => 'API URL',
                'type' => 'text',
                'secret' => false,
                'required' => false,
                'placeholder' => 'https://payment.zalopay.vn',
            ],
        ],
    ];

    public function __construct(
        protected PaymentGatewayConfigService $configs,
    ) {}

    /**
     * Trang cài đặt cổng thanh toán.
     */
    public function index(): View
    {
        return view('platform.payment-gateways.index', [
            'gateways' => $this->configs->overview(),
            'fields' => self::FIELDS,
            'defaultGateway' => $this->configs->defaultGateway(),
            'activeGateways' => $this->configs->activeGateways(),
        ]);
    }

    /**
     * Lưu cấu hình một cổng.
     */
    public function update(Request $request, string $gateway): RedirectResponse
    {
        $gateway = $this->normalize($gateway);

        $definitions = self::FIELDS[$gateway] ?? [];

        // Mọi field được namespace theo cổng (`settings.momo.*`,
        // `credentials.momo.*`) để 2 form trên cùng trang không lẫn nhau khi
        // validate fail (flash old input).
        $rules = [
            'settings.'.$gateway.'.name' => ['nullable', 'string', 'max:100'],
            'settings.'.$gateway.'.notes' => ['nullable', 'string', 'max:1000'],
            'settings.'.$gateway.'.is_active' => ['nullable', 'boolean'],
            'settings.'.$gateway.'.is_default' => ['nullable', 'boolean'],
        ];

        foreach ($definitions as $field) {
            $rules['credentials.'.$gateway.'.'.$field['key']] = ['nullable', 'string', 'max:500'];
        }

        $data = $request->validate($rules);

        $settings = (array) ($data['settings'][$gateway] ?? []);
        $credentials = (array) ($data['credentials'][$gateway] ?? []);

        // Ô mật khẩu để trống → bỏ khỏi payload, service sẽ giữ giá trị cũ.
        foreach ($definitions as $field) {
            if ($field['secret'] && ($credentials[$field['key']] ?? '') === '') {
                unset($credentials[$field['key']]);
            }
        }

        // Bắt buộc phải có đủ thông tin bắt buộc (kể cả khi giữ giá trị cũ).
        $merged = $credentials + (array) $this->configs->record($gateway)?->credentials();

        if (! $this->configs->hasRequiredCredentials($gateway, $merged)) {
            return back()
                ->withInput()
                ->withErrors([
                    'credentials.'.$gateway => 'Thiếu thông tin bắt buộc: '
                        .$this->missingLabels($gateway, $merged).'.',
                ]);
        }

        $this->configs->save(
            $gateway,
            $credentials,
            (bool) ($settings['is_active'] ?? false),
            (bool) ($settings['is_default'] ?? false),
            $settings['name'] ?? null,
            $settings['notes'] ?? null,
            $request->user()?->getKey(),
        );

        return back()->with('status', 'Đã lưu cấu hình cổng '.Payment::gatewayLabel($gateway).'.');
    }

    /**
     * Bật/tắt nhanh một cổng (không cần nhập lại thông tin).
     */
    public function toggle(Request $request, string $gateway): RedirectResponse
    {
        $gateway = $this->normalize($gateway);

        $record = $this->configs->record($gateway);

        if ($record === null) {
            return back()->with('error', 'Cổng này chưa được cấu hình.');
        }

        $record->update(['is_active' => ! $record->is_active]);

        $this->configs->flushCache();

        return back()->with('status', $record->fresh()->is_active
            ? 'Đã bật cổng '.Payment::gatewayLabel($gateway).'.'
            : 'Đã tắt cổng '.Payment::gatewayLabel($gateway).'.');
    }

    /**
     * Đặt một cổng làm mặc định.
     */
    public function makeDefault(Request $request, string $gateway): RedirectResponse
    {
        $gateway = $this->normalize($gateway);

        $record = $this->configs->record($gateway);

        if ($record === null || ! $record->isConfigured()) {
            return back()->with('error', 'Cổng này chưa có đủ thông tin để đặt làm mặc định.');
        }

        $record->update(['is_default' => true, 'is_active' => true]);

        $this->configs->flushCache();

        return back()->with('status', 'Đã đặt '.Payment::gatewayLabel($gateway).' làm cổng thanh toán mặc định.');
    }

    /**
     * Xoá cấu hình (quay về dùng `.env`).
     */
    public function destroy(Request $request, string $gateway): RedirectResponse
    {
        $gateway = $this->normalize($gateway);

        $this->configs->delete($gateway);

        return back()->with('status', 'Đã xoá cấu hình '.Payment::gatewayLabel($gateway).'. Hệ thống dùng lại giá trị trong .env.');
    }

    /**
     * Kiểm tra kết nối tới cổng thanh toán.
     */
    public function test(Request $request, string $gateway): JsonResponse
    {
        $gateway = $this->normalize($gateway);

        if ($gateway === Payment::GATEWAY_MANUAL) {
            return response()->json([
                'success' => false,
                'message' => 'Cổng thủ công không cần kiểm tra kết nối.',
            ]);
        }

        if (! $this->configs->isUsable($gateway)) {
            return response()->json([
                'success' => false,
                'message' => 'Cổng chưa được bật hoặc thiếu thông tin bắt buộc.',
            ], 422);
        }

        $config = $this->configs->config($gateway);

        // Chỉ kiểm tra cấu hình & khả năng kết nối — KHÔNG tạo giao dịch thật
        // (tránh sinh đơn rác trên hệ thống cổng).
        $url = (string) ($config['api_url'] ?? '');

        $reachable = false;
        $message = '';

        try {
            $response = \Illuminate\Support\Facades\Http::acceptJson()
                ->connectTimeout(5)
                ->timeout(10)
                ->withOptions(['verify' => (bool) config('payment.http.verify_ssl', true)])
                ->get($url);

            $reachable = true;
            $message = 'Đã kết nối được tới '.$url.' (HTTP '.$response->status().').';
        } catch (\Throwable $e) {
            $message = 'Không kết nối được tới '.$url.': '.$e->getMessage();
        }

        Log::info('Kiểm tra kết nối cổng thanh toán.', [
            'gateway' => $gateway,
            'reachable' => $reachable,
        ]);

        return response()->json([
            'success' => $reachable,
            'message' => $message,
            'gateway' => $gateway,
        ], $reachable ? 200 : 422);
    }

    /**
     * Chuẩn hoá tên cổng.
     */
    protected function normalize(string $gateway): string
    {
        $gateway = strtolower(trim($gateway));

        return array_key_exists($gateway, self::FIELDS) ? $gateway : Payment::GATEWAY_MANUAL;
    }

    /**
     * Danh sách nhãn các trường bắt buộc còn thiếu.
     *
     * @param  array<string, mixed>  $credentials
     */
    protected function missingLabels(string $gateway, array $credentials): string
    {
        $missing = [];

        foreach (self::FIELDS[$gateway] ?? [] as $field) {
            if (! $field['required']) {
                continue;
            }

            if (($credentials[$field['key']] ?? '') === '') {
                $missing[] = $field['label'];
            }
        }

        return $missing === [] ? '—' : implode(', ', $missing);
    }
}

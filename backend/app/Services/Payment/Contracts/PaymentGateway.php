<?php

namespace App\Services\Payment\Contracts;

use App\Services\Payment\Data\PaymentContext;
use App\Services\Payment\Data\PaymentIntent;
use App\Services\Payment\Data\PaymentResult;
use Illuminate\Http\Request;

/**
 * Hợp đồng chung cho mọi cổng thanh toán.
 *
 * Thêm cổng mới chỉ cần:
 * 1. Tạo class trong `App\Services\Payment\Gateways` hiện thực interface này.
 * 2. Đăng ký vào `PaymentService::$gateways`.
 *
 * Quy tắc bắt buộc của mọi cổng:
 * - `verifyNotification()` phải xác thực chữ ký trước khi tin dữ liệu.
 * - `parseNotification()` chỉ được gọi sau khi chữ ký hợp lệ.
 */
interface PaymentGateway
{
    /**
     * Khoá cổng ('momo' | 'zalopay' | 'manual').
     */
    public function key(): string;

    /**
     * Tạo giao dịch thanh toán và trả về thông tin chuyển hướng.
     */
    public function createPayment(PaymentContext $context): PaymentIntent;

    /**
     * Xác thực chữ ký của thông báo webhook.
     *
     * Trả `false` nếu chữ ký sai hoặc thiếu — lúc đó KHÔNG được kích hoạt gói.
     */
    public function verifyNotification(Request $request): bool;

    /**
     * Phân tích nội dung thông báo webhook thành kết quả chuẩn.
     *
     * Chỉ gọi sau khi `verifyNotification()` trả `true`.
     */
    public function parseNotification(Request $request): PaymentResult;
}

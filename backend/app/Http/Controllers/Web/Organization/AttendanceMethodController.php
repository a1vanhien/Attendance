<?php

namespace App\Http\Controllers\Web\Organization;

use App\Http\Controllers\Controller;
use App\Http\Controllers\Web\Organization\Concerns\RedirectsToSettingsHub;
use App\Models\AttendanceMethod;
use App\Models\Organization;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;

/**
 * Cấu hình phương thức điểm danh của tổ chức (Giai đoạn 3 — hạng mục 3.9).
 *
 * Mỗi tổ chức bật các phương thức: khuôn mặt, GPS, thủ công.
 * Phương thức mặc định được dùng khi tạo phiên mới.
*/
class AttendanceMethodController extends Controller
{
    use RedirectsToSettingsHub;

    public function edit(Request $request)
    {
        $organization = $this->organization($request);

        $configured = AttendanceMethod::query()
            ->where('organization_id', $organization->getKey())
            ->get()
            ->keyBy('method');

        $methods = [];

        foreach (config('attendance.methods') as $method) {
            $methods[] = [
                'method' => $method,
                'label' => self::methodLabel($method),
                'description' => self::methodDescription($method),
                'is_enabled' => (bool) ($configured[$method]?->is_enabled ?? false),
                'is_default' => (bool) ($configured[$method]?->is_default ?? false),
            ];
        }

        return view('organization.attendance.methods', [
            'organization' => $organization,
            'methods' => $methods,
            'faceMaxRetries' => self::faceMaxRetries($organization),
            'faceMaxRetriesLimit' => (int) config('attendance.face.max_retries_limit', 10),
            'faceReviewThreshold' => self::faceReviewThreshold($organization),
            'faceReviewThresholdLimit' => (int) config('attendance.face.review_threshold_limit', 10),
        ]);
    }

    public function update(Request $request): RedirectResponse
    {
        $organization = $this->organization($request);

        $supported = config('attendance.methods');

        $data = $request->validate([
            'enabled' => ['nullable', 'array'],
            'enabled.*' => ['string', Rule::in($supported)],
            'default' => ['nullable', 'string', Rule::in($supported)],
            // Số lần tự động nhận diện lại khuôn mặt khi lần đầu thất bại.
            'face_max_retries' => [
                'nullable',
                'integer',
                'min:0',
                'max:'.(int) config('attendance.face.max_retries_limit', 10),
            ],
            // Số lần khuôn mặt không khớp trước khi hỏi gửi yêu cầu xác nhận.
            'face_review_threshold' => [
                'nullable',
                'integer',
                'min:0',
                'max:'.(int) config('attendance.face.review_threshold_limit', 10),
            ],
        ], [
            'enabled.*.in' => 'Phương thức điểm danh không hợp lệ.',
            'default.in' => 'Phương thức mặc định không hợp lệ.',
            'face_max_retries.max' => 'Số lần nhận diện lại tối đa là '
                .(int) config('attendance.face.max_retries_limit', 10).'.',
            'face_max_retries.min' => 'Số lần nhận diện lại không được âm.',
            'face_review_threshold.max' => 'Ngưỡng yêu cầu xác nhận tối đa là '
                .(int) config('attendance.face.review_threshold_limit', 10).'.',
            'face_review_threshold.min' => 'Ngưỡng yêu cầu xác nhận không được âm.',
        ]);

        $enabled = array_values(array_intersect($data['enabled'] ?? [], $supported));
        $default = $data['default'] ?? null;

        if ($default !== null && ! in_array($default, $enabled, true)) {
            $default = null;
        }

        $faceMaxRetries = (int) ($data['face_max_retries'] ?? self::faceMaxRetries($organization));
        $faceReviewThreshold = (int) ($data['face_review_threshold'] ?? self::faceReviewThreshold($organization));

        DB::transaction(function () use ($organization, $supported, $enabled, $default, $faceMaxRetries, $faceReviewThreshold): void {
            foreach ($supported as $method) {
                AttendanceMethod::query()->updateOrCreate(
                    [
                        'organization_id' => $organization->getKey(),
                        'method' => $method,
                    ],
                    [
                        'is_enabled' => in_array($method, $enabled, true),
                        'is_default' => $default !== null && $method === $default,
                        'config_json' => $method === 'face'
                            ? [
                                'max_retries' => $faceMaxRetries,
                                'review_threshold' => $faceReviewThreshold,
                            ]
                            : null,
                    ]
                );
            }
        });

        return $this->redirectAfterSave(
            $request,
            'organization.methods.edit',
            [],
            'Đã lưu cấu hình phương thức điểm danh.'
        );
    }

    /**
     * Số lần tự động nhận diện lại khuôn mặt của tổ chức.
     *
     * Đọc từ cấu hình phương thức "face"; nếu chưa cấu hình thì lấy mặc định
     * trong `config/attendance.php`.
    */
    public static function faceMaxRetries(Organization $organization): int
    {
        return AttendanceMethod::faceMaxRetries((int) $organization->getKey());
    }

    /**
     * Số lần khuôn mặt không khớp trước khi hỏi thành viên gửi yêu cầu
     * xác nhận thủ công cho giảng viên.
    */
    public static function faceReviewThreshold(Organization $organization): int
    {
        return AttendanceMethod::faceReviewThreshold((int) $organization->getKey());
    }

    /**
     * Nhãn tiếng Việt của phương thức điểm danh.
    */
    public static function methodLabel(string $method): string
    {
        return match ($method) {
            'qr' => 'Mã QR',
            'face' => 'Khuôn mặt & liveness',
            'gps' => 'Vị trí GPS',
            'manual' => 'Thủ công',
            default => $method,
        };
    }

    /**
     * Mô tả ngắn phương thức điểm danh.
    */
    public static function methodDescription(string $method): string
    {
        return match ($method) {
            'qr' => 'Thành viên quét mã QR động trên màn hình giảng viên để điểm danh.',
            'face' => 'Nhận diện khuôn mặt kết hợp kiểm tra liveness (Giai đoạn 4).',
            'gps' => 'Kiểm tra vị trí trong bán kính cho phép (Giai đoạn 5).',
            'manual' => 'Giảng viên đánh dấu trực tiếp, bắt buộc ghi lý do.',
            default => '',
        };
    }

    protected function organization(Request $request): Organization
    {
        $organization = $request->attributes->get('organization');

        abort_if($organization === null, 404);

        return $organization;
    }
}

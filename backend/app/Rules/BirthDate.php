<?php

namespace App\Rules;

use Closure;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Support\Carbon;

/**
 * Ngày sinh — chấp nhận định dạng `dd/mm/yyyy` (định dạng hiển thị của hệ
 * thống) và `yyyy-mm-dd` (định dạng ISO, dùng cho import CSV / API).
 *
 * Bổ sung: ngày sinh phải nằm trong quá khứ và không vượt quá 120 tuổi.
 */
class BirthDate implements ValidationRule
{
    /**
     * @param  string|null  $maxAge  Số năm tối đa (mặc định 120).
     */
    public function __construct(
        private readonly ?int $maxAge = 120,
    ) {}

    /**
     * Các định dạng được chấp nhận (theo thứ tự ưu tiên).
     *
     * @var array<int, string>
     */
    public const FORMATS = ['d/m/Y', 'd-m-Y', 'd.m.Y', 'Y-m-d'];

    public function validate(string $attribute, mixed $value, Closure $fail): void
    {
        if (! is_string($value) || trim($value) === '') {
            $fail('Ngày sinh là bắt buộc.');

            return;
        }

        $parsed = self::parse(trim($value));

        if ($parsed === null) {
            $fail('Ngày sinh không hợp lệ — định dạng phải là dd/mm/yyyy.');

            return;
        }

        if ($parsed->isFuture()) {
            $fail('Ngày sinh phải trước ngày hôm nay.');

            return;
        }

        if ($parsed->diffInYears(now()) > $this->maxAge) {
            $fail('Ngày sinh không hợp lệ.');

            return;
        }
    }

    /**
     * Chuyển chuỗi ngày (dd/mm/yyyy hoặc yyyy-mm-dd) thành `Y-m-d`.
     *
     * Trả về `null` khi không hợp lệ.
     */
    public static function normalize(mixed $value): ?string
    {
        $parsed = self::parse(is_string($value) ? trim($value) : '');

        return $parsed?->toDateString();
    }

    /**
     * Chuyển chuỗi ngày thành Carbon (null khi không hợp lệ).
     */
    public static function parse(string $value): ?Carbon
    {
        foreach (self::FORMATS as $format) {
            try {
                $parsed = Carbon::createFromFormat($format, $value);
            } catch (\Throwable) {
                continue;
            }

            if ($parsed !== false && $parsed->format($format) === $value) {
                return $parsed;
            }
        }

        return null;
    }
}

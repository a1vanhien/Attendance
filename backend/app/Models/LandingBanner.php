<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\SoftDeletes;

/**
 * Banner (ảnh) trên trang chủ công khai.
 *
 * Ảnh lưu trên disk `public` (`storage/app/public/landing/...`) vì trang chủ
 * là trang CÔNG KHAI — browser phải tải được ảnh trực tiếp, không qua
 * controller có kiểm tra quyền.
 *
 * @property int $id
 * @property string|null $title
 * @property string|null $subtitle
 * @property string|null $link_url
 * @property string|null $image_path
 * @property string|null $fallback_image
 * @property int $sort_order
 * @property bool $is_active
 */
class LandingBanner extends BaseModel
{
    use HasFactory;
    use SoftDeletes;

    /**
     * Thư mục lưu ảnh banner trên disk `public`.
     */
    public const IMAGE_DIRECTORY = 'landing/banners';

    /**
     * Kích thước tối đa của ảnh banner (5 MB).
     */
    public const MAX_KB = 5120;

    protected $fillable = [
        'title',
        'subtitle',
        'link_url',
        'image_path',
        'fallback_image',
        'sort_order',
        'is_active',
        'created_by_user_id',
    ];

    protected function casts(): array
    {
        return [
            'is_active' => 'boolean',
            'sort_order' => 'integer',
        ];
    }

    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by_user_id');
    }

    /**
     * Banner đang bật, sắp xếp theo thứ tự.
     */
    public function scopeActive(Builder $query): Builder
    {
        return $query->where('is_active', true);
    }

    /**
     * URL hiển thị của ảnh banner.
     *
     * Ưu tiên ảnh đã upload; nếu không có thì dùng ảnh dự phòng; cuối cùng
     * là asset tĩnh đi kèm để trang không bị "vỡ" khi admin chưa upload ảnh.
     */
    public function imageUrl(): string
    {
        if (is_string($this->image_path) && $this->image_path !== '') {
            return asset('storage/'.ltrim($this->image_path, '/'));
        }

        if (is_string($this->fallback_image) && $this->fallback_image !== '') {
            return $this->fallback_image;
        }

        return asset('images/landing-banner-fallback.svg');
    }

    /**
     * Link khi bấm vào banner (null = không bấm được).
     */
    public function link(): ?string
    {
        $url = $this->link_url;

        if (! is_string($url) || trim($url) === '') {
            return null;
        }

        return trim($url);
    }
}

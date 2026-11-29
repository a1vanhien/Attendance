<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Hồ sơ mở rộng của tổ chức.
 */
class OrganizationProfile extends BaseTenantModel
{
    use HasFactory;

    protected $fillable = [
        'organization_id',
        'description',
        'primary_color',
        'secondary_color',
        'logo_path',
        'support_email',
        'support_phone',
        'website',
        'attendance_notice',
        'settings_json',
    ];

    protected function casts(): array
    {
        return [
            'settings_json' => 'array',
        ];
    }

    public function organization(): BelongsTo
    {
        return $this->belongsTo(Organization::class);
    }
}

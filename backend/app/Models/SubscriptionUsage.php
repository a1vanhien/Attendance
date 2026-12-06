<?php

namespace App\Models;

use App\Models\Concerns\HasOrganizationQueries;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Bộ đếm hiện tại so với hạn mức của gói, theo chu kỳ tháng.
*/
class SubscriptionUsage extends BaseModel
{
    use HasFactory;
    use HasOrganizationQueries;

    protected $fillable = [
        'organization_id',
        'subscription_id',
        'period_year',
        'period_month',
        'members_count',
        'sessions_count',
        'attempts_count',
        'ai_recognitions_count',
        'face_enrollments_count',
    ];

    protected function casts(): array
    {
        return [
            'period_year' => 'integer',
            'period_month' => 'integer',
        ];
    }

    public function subscription(): BelongsTo
    {
        return $this->belongsTo(Subscription::class);
    }

    public function organization(): BelongsTo
    {
        return $this->belongsTo(Organization::class);
    }
}

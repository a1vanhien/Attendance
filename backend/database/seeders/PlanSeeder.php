<?php

namespace Database\Seeders;

use App\Models\Plan;
use Illuminate\Database\Seeder;

class PlanSeeder extends Seeder
{
    public function run(): void
    {
        $plans = [
            [
                'code' => 'trial',
                'name' => 'Dùng thử',
                'description' => 'Gói miễn phí dùng để đánh giá năng lực hệ thống trong 30 ngày.',
                'price' => 0,
                'currency' => 'VND',
                'billing_period' => 'monthly',
                'duration_days' => 30,
                'max_members' => 100,
                'max_sessions_per_month' => 50,
                'max_attempts_per_month' => 2000,
                'max_ai_recognitions_per_month' => 500,
                'features_json' => ['qr' => true, 'face' => false, 'gps' => false, 'realtime' => false],
                'is_active' => true,
            ],
            [
                'code' => 'basic',
                'name' => 'Cơ bản',
                'description' => 'Phù hợp trung tâm đào tạo nhỏ và doanh nghiệp vừa.',
                'price' => 3_000_000,
                'currency' => 'VND',
                'billing_period' => 'yearly',
                'duration_days' => 365,
                'max_members' => 500,
                'max_sessions_per_month' => 1000,
                'max_attempts_per_month' => 30000,
                'max_ai_recognitions_per_month' => 10000,
                'features_json' => ['qr' => true, 'face' => true, 'gps' => true, 'realtime' => true],
                'is_active' => true,
            ],
            [
                'code' => 'professional',
                'name' => 'Chuyên nghiệp',
                'description' => 'Phù hợp trường cao đẳng và trung tâm đào tạo quy mô lớn.',
                'price' => 9_000_000,
                'currency' => 'VND',
                'billing_period' => 'yearly',
                'duration_days' => 365,
                'max_members' => 3000,
                'max_sessions_per_month' => 10000,
                'max_attempts_per_month' => 200000,
                'max_ai_recognitions_per_month' => 80000,
                'features_json' => ['qr' => true, 'face' => true, 'gps' => true, 'realtime' => true, 'export' => true],
                'is_active' => true,
            ],
            [
                'code' => 'enterprise',
                'name' => 'Doanh nghiệp',
                'description' => 'Không giới hạn thành viên, hỗ trợ triển khai riêng.',
                'price' => 0,
                'currency' => 'VND',
                'billing_period' => 'yearly',
                'duration_days' => 365,
                'max_members' => null,
                'max_sessions_per_month' => null,
                'max_attempts_per_month' => null,
                'max_ai_recognitions_per_month' => null,
                'features_json' => ['qr' => true, 'face' => true, 'gps' => true, 'realtime' => true, 'export' => true, 'sla' => true],
                'is_active' => true,
            ],
        ];

        foreach ($plans as $plan) {
            Plan::updateOrCreate(['code' => $plan['code']], $plan);
        }
    }
}

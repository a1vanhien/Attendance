<?php

namespace Database\Factories;

use App\Models\AttendanceSession;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Carbon;

/**
 * @extends Factory<AttendanceSession>
 */
class AttendanceSessionFactory extends Factory
{
    protected $model = AttendanceSession::class;

    public function definition(): array
    {
        $start = fake()->dateTimeBetween('-90 days', 'now');

        return [
            'organization_id' => null,
            'class_id' => null,
            'session_code' => strtoupper(fake()->unique()->lexify('??????')),
            'title' => fake()->randomElement([
                'Buổi học buổi sáng',
                'Buổi học buổi chiều',
                'Buổi học tối',
                'Kiểm tra giữa kỳ',
                'Buổi thực hành',
                'Hội thảo chuyên đề',
                'Lớp bù',
                'Đề thi cuối kỳ',
            ]).' '.fake()->unique()->numberBetween(1, 99999),
            'session_date' => Carbon::instance($start)->format('Y-m-d'),
            'start_time' => Carbon::instance($start)->setTime(fake()->randomElement([7, 8, 9, 13, 14, 18]), fake()->randomElement([0, 30])),
            'end_time' => Carbon::instance($start)->addHours(fake()->randomElement([2, 3, 4])),
            'late_after_minutes' => fake()->randomElement([5, 10, 15]),
            'allowed_methods' => 'qr,face,gps',
            'require_face' => false,
            'require_gps' => false,
            'gps_radius_m' => 150,
            'qr_ttl_seconds' => 30,
            'status' => 'closed',
            'closed_at' => Carbon::instance($start)->addHours(3),
        ];
    }

    public function open(): static
    {
        return $this->state(fn (array $attributes): array => [
            'status' => 'open',
            'closed_at' => null,
        ]);
    }

    public function scheduled(): static
    {
        return $this->state(fn (array $attributes): array => [
            'status' => 'scheduled',
            'closed_at' => null,
        ]);
    }

    public function cancelled(): static
    {
        return $this->state(fn (array $attributes): array => [
            'status' => 'cancelled',
        ]);
    }
}

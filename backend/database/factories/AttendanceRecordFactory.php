<?php

namespace Database\Factories;

use App\Models\AttendanceRecord;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<AttendanceRecord>
 */
class AttendanceRecordFactory extends Factory
{
    protected $model = AttendanceRecord::class;

    public function definition(): array
    {
        $status = fake()->randomElement([
            'present', 'present', 'present', 'present',
            'late', 'late',
            'absent',
            'excused',
        ]);

        $method = fake()->randomElement(['qr', 'qr', 'qr', 'face', 'gps', 'manual']);

        $checkedInAt = $status === 'absent' || $status === 'excused'
            ? null
            : fake()->dateTimeBetween('-90 days', 'now');

        return [
            'organization_id' => null,
            'session_id' => null,
            'member_id' => null,
            'status' => $status,
            'method' => $status === 'absent' ? null : $method,
            'face_similarity' => $method === 'face' ? fake()->randomFloat(4, 0.55, 0.99) : null,
            'liveness_passed' => $method === 'face' ? fake()->boolean(90) : null,
            'distance_m' => $method === 'gps' ? fake()->numberBetween(5, 180) : null,
            'checked_in_at' => $checkedInAt,
            'source' => $method === 'manual' ? 'instructor' : 'self',
            'note' => null,
        ];
    }

    public function present(): static
    {
        return $this->state(fn (array $attributes): array => [
            'status' => 'present',
            'method' => 'qr',
            'source' => 'self',
            'checked_in_at' => fake()->dateTimeBetween('-90 days', 'now'),
        ]);
    }

    public function late(): static
    {
        return $this->state(fn (array $attributes): array => [
            'status' => 'late',
            'method' => 'qr',
            'source' => 'self',
            'checked_in_at' => fake()->dateTimeBetween('-90 days', 'now'),
        ]);
    }

    public function absent(): static
    {
        return $this->state(fn (array $attributes): array => [
            'status' => 'absent',
            'method' => null,
            'source' => 'auto',
            'checked_in_at' => null,
        ]);
    }
}

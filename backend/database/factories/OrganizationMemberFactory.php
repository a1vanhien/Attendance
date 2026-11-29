<?php

namespace Database\Factories;

use App\Models\OrganizationMember;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<OrganizationMember>
 */
class OrganizationMemberFactory extends Factory
{
    protected $model = OrganizationMember::class;

    public function definition(): array
    {
        $name = fake()->name();

        return [
            'organization_id' => null,
            'user_id' => null,
            'member_code' => strtoupper(fake()->unique()->lexify('SV######')),
            'full_name' => $name,
            'email' => fake()->unique()->safeEmail(),
            'phone' => '09'.fake()->numerify('########'),
            'department_id' => null,
            'status' => 'active',
            'joined_at' => fake()->dateTimeBetween('-3 years', '-1 month')->format('Y-m-d'),
            'dob' => fake()->dateTimeBetween('-25 years', '-18 years')->format('Y-m-d'),
            'gender' => fake()->randomElement(['male', 'female', 'other', 'unknown']),
            'face_status' => fake()->randomElement(['none', 'none', 'enrolled']),
        ];
    }

    public function student(): static
    {
        return $this->state(fn (array $attributes): array => [
            'role_id' => \App\Models\Role::query()
                ->where('slug', 'student')
                ->value('id'),
        ]);
    }

    public function lecturer(): static
    {
        return $this->state(fn (array $attributes): array => [
            'role_id' => \App\Models\Role::query()
                ->where('slug', 'instructor')
                ->value('id'),
        ]);
    }

    public function employee(): static
    {
        return $this->state(fn (array $attributes): array => [
            'role_id' => \App\Models\Role::query()
                ->where('slug', 'dept-head')
                ->value('id'),
        ]);
    }

    public function graduated(): static
    {
        return $this->state(fn (array $attributes): array => [
            'status' => 'graduated',
        ]);
    }
}

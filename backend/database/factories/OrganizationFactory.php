<?php

namespace Database\Factories;

use App\Models\Organization;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Str;

/**
 * @extends Factory<Organization>
 */
class OrganizationFactory extends Factory
{
    protected $model = Organization::class;

    public function definition(): array
    {
        $name = fake()->unique()->company().' '.fake()->randomElement(['Trường', 'Trung tâm', 'Công ty', 'Viện', 'Học viện']);

        return [
            'name' => $name,
            'slug' => Str::slug($name).'-'.Str::lower(Str::random(6)),
            'type' => fake()->randomElement(Organization::types()),
            'status' => Organization::STATUS_ACTIVE,
            'contact_email' => fake()->unique()->companyEmail(),
            'contact_phone' => '09'.fake()->numerify('########'),
            'address' => fake()->address(),
            'tax_code' => fake()->numerify('##########'),
            'timezone' => 'Asia/Ho_Chi_Minh',
            'locale' => 'vi',
            'approved_at' => now(),
            'activated_at' => now(),
        ];
    }

    public function pending(): static
    {
        return $this->state(fn (array $attributes): array => [
            'status' => Organization::STATUS_PENDING,
            'approved_at' => null,
            'activated_at' => null,
        ]);
    }

    public function suspended(): static
    {
        return $this->state(fn (array $attributes): array => [
            'status' => Organization::STATUS_SUSPENDED,
        ]);
    }

    public function expired(): static
    {
        return $this->state(fn (array $attributes): array => [
            'status' => Organization::STATUS_EXPIRED,
        ]);
    }

    public function university(): static
    {
        return $this->state(fn (array $attributes): array => [
            'type' => 'university',
        ]);
    }

    public function company(): static
    {
        return $this->state(fn (array $attributes): array => [
            'type' => 'company',
        ]);
    }
}

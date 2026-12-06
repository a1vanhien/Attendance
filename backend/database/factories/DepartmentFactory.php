<?php

namespace Database\Factories;

use App\Models\Department;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Department>
*/
class DepartmentFactory extends Factory
{
    protected $model = Department::class;

    public function definition(): array
    {
        // KHÔNG dùng `unique()` ở đây: Faker chỉ có ~15 mục nên sẽ hết
        // nguồn sinh khi seed nhiều đơn vị. Tính duy nhất do seeder đảm bảo.
        $name = fake()->randomElement([
            'Khoa Toán Tin',
            'Khoa Cơ khí',
            'Khoa Điện tử',
            'Khoa Hoá học',
            'Khoa Vật lý',
            'Khoa Sinh học',
            'Khoa Kinh tế',
            'Khoa Luật',
            'Khoa Y tế',
            'Khoa Nông nghiệp',
            'Phòng Hành chính',
            'Phòng Tài vụ',
            'Phòng Thanh tra',
            'Ban Đối tác ngoại',
            'Trung tâm Đào tạo',
        ]).' '.fake()->unique()->numberBetween(1, 99999);

        return [
            'parent_id' => null,
            'code' => strtoupper(fake()->unique()->lexify('???')),
            'name' => $name,
            'type' => fake()->randomElement(Department::types()),
            'sort_order' => fake()->numberBetween(0, 50),
        ];
    }

    public function child(Department $parent): static
    {
        return $this->state(fn (array $attributes): array => [
            'parent_id' => $parent->getKey(),
            // Đơn vị con của 1 Khoa là 1 Ngành.
            'type' => 'major',
        ]);
    }
}

<?php

namespace Database\Factories;

use App\Models\ClassRoom;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<ClassRoom>
 */
class ClassRoomFactory extends Factory
{
    protected $model = ClassRoom::class;

    public function definition(): array
    {
        $code = strtoupper(fake()->unique()->lexify('???-?'));

        return [
            'department_id' => null,
            'course_id' => null,
            'code' => $code,
            'name' => 'Lớp '.fake()->randomElement([
                'Lập trình hướng đối tượng',
                'Cơ sở dữ liệu',
                'Mạng máy tính',
                'Kiểm thử phần mềm',
                'Trí tuệ nhân tạo',
                'Lập trình web',
                'Phân tích thiết kế hệ thống',
            ]).' '.fake()->unique()->numberBetween(1, 99999),
            'status' => 'active',
        ];
    }
}

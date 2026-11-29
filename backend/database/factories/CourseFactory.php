<?php

namespace Database\Factories;

use App\Models\Course;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Course>
 */
class CourseFactory extends Factory
{
    protected $model = Course::class;

    public function definition(): array
    {
        // Không dùng `unique()` cho danh sách cố định (chỉ ~14 mục) để tránh
        // hết nguồn sinh khi seed nhiều khóa học.
        $code = strtoupper(fake()->unique()->lexify('??###'));

        return [
            'department_id' => null,
            'code' => $code,
            'name' => fake()->randomElement([
                'Lập trình hướng đối tượng',
                'Cấu trúc dữ liệu & Giải thuật',
                'Cơ sở dữ liệu',
                'Mạng máy tính',
                'Hệ điều hành',
                'Kiểm thử phần mềm',
                'Phân tích thiết kế hệ thống',
                'Trí tuệ nhân tạo',
                'An toàn thông tin',
                'Lập trình web',
                'Lập trình mobile',
                'Phân tích dữ liệu lớn',
                'Quản trị mạng',
                'Nhập môn lập trình',
                'Cấu trúc dữ liệu nâng cao',
            ]).' '.fake()->unique()->numberBetween(1, 99999),
            'description' => fake()->paragraph(),
            'credit_hours' => fake()->randomElement([2, 3, 4, 5]),
            'type' => fake()->randomElement(Course::types()),
            'is_active' => true,
        ];
    }
}

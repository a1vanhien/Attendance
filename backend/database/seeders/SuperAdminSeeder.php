<?php

namespace Database\Seeders;

use App\Models\User;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\Hash;

/**
 * Tài khoản Super Admin nền tảng.
 *
 * Mật khẩu mặc định: "password" — BẮT BUỘC đổi khi triển khai thật.
 */
class SuperAdminSeeder extends Seeder
{
    public function run(): void
    {
        $email = config('platform.admin_email');
        $password = env('PLATFORM_ADMIN_PASSWORD', 'password');

        $admin = User::updateOrCreate(
            ['email' => $email],
            [
                'name' => config('platform.admin_name'),
                'password' => Hash::make($password),
                'is_platform_admin' => true,
                'email_verified_at' => now(),
            ]
        );

        $this->command?->info("Super Admin: {$email}");
    }
}

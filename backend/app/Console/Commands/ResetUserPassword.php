<?php

namespace App\Console\Commands;

use App\Models\User;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Hash;

/**
 * Đặt lại mật khẩu tài khoản (công cụ phát triển cục bộ).
 */
class ResetUserPassword extends Command
{
    protected $signature = 'user:reset-password {email} {password}';

    protected $description = 'Đặt lại mật khẩu cho một tài khoản.';

    public function handle(): int
    {
        $email = (string) $this->argument('email');
        $password = (string) $this->argument('password');

        $user = User::query()->where('email', $email)->first();

        if ($user === null) {
            $this->error('Không tìm thấy tài khoản '.$email);

            return self::FAILURE;
        }

        $user->forceFill(['password' => Hash::make($password)])->save();

        $this->info('Đã đặt lại mật khẩu cho '.$email);

        return self::SUCCESS;
    }
}

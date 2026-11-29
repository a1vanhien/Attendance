<?php

use App\Providers\AppServiceProvider;
use App\Providers\AuthServiceProvider;
use Illuminate\Broadcasting\BroadcastServiceProvider;

return [
    AppServiceProvider::class,
    AuthServiceProvider::class,

    // Đăng ký broadcaster (Reverb / log / null) cho realtime GĐ5.
    BroadcastServiceProvider::class,
];

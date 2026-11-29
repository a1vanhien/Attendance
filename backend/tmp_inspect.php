<?php

require __DIR__.'/vendor/autoload.php';

$app = require_once __DIR__.'/bootstrap/app.php';
$app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();

$u = App\Models\User::find(5017);
echo 'hash = '.$u->password."\n";
foreach (['password', 'Password123', '123456', 'a10vanhien@gmail.com', 'vanhien'] as $p) {
    echo $p.' => '.(Illuminate\Support\Facades\Hash::check($p, $u->password) ? 'MATCH' : 'no')."\n";
}

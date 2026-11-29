<?php

namespace Database\Seeders;

use App\Models\Permission;
use App\Support\PermissionCatalog;
use Illuminate\Database\Seeder;

class PermissionSeeder extends Seeder
{
    public function run(): void
    {
        foreach (PermissionCatalog::PERMISSIONS as $name => $meta) {
            Permission::updateOrCreate(
                ['name' => $name],
                ['module' => $meta['module'], 'description' => $meta['description']]
            );
        }
    }
}

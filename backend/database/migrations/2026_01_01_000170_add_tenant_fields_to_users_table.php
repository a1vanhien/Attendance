<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('users', function (Blueprint $table): void {
            $table->foreignId('organization_id')->nullable()->after('id')->constrained('organizations')->nullOnDelete();
            $table->string('avatar_path', 255)->nullable()->after('email');
            $table->boolean('is_platform_admin')->default(false)->after('password');
            $table->timestamp('last_login_at')->nullable()->after('is_platform_admin');
            $table->string('mfa_secret', 255)->nullable()->after('last_login_at');
            $table->timestamp('mfa_enabled_at')->nullable()->after('mfa_secret');
            $table->boolean('must_change_password')->default(false)->after('mfa_enabled_at');
            $table->string('phone', 30)->nullable()->after('email_verified_at');

            $table->index(['organization_id', 'is_platform_admin'], 'users_org_admin_idx');
        });
    }

    public function down(): void
    {
        Schema::table('users', function (Blueprint $table): void {
            $table->dropColumn([
                'organization_id',
                'avatar_path',
                'is_platform_admin',
                'last_login_at',
                'mfa_secret',
                'mfa_enabled_at',
                'must_change_password',
            ]);
        });
    }
};

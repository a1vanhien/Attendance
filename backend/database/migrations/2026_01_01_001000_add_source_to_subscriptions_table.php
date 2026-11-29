<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('subscriptions', function (Blueprint $table): void {
            // Nguồn phát sinh thuê bao: tổ chức tự xin hay Super Admin gán tay.
            $table->string('source', 20)->default('platform')->after('status');
            $table->foreignId('requested_by_user_id')->nullable()->after('source')
                ->constrained('users')->nullOnDelete();
            $table->text('notes')->nullable()->after('requested_by_user_id');
        });
    }

    public function down(): void
    {
        Schema::table('subscriptions', function (Blueprint $table): void {
            $table->dropColumn(['source', 'requested_by_user_id', 'notes']);
        });
    }
};

<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('organizations', function (Blueprint $table): void {
            $table->id();
            $table->string('name', 200);
            $table->string('slug', 120)->unique();
            $table->enum('type', ['university', 'college', 'school', 'training_center', 'company', 'other'])->default('other');
            $table->enum('status', ['pending', 'active', 'suspended', 'expired', 'cancelled'])->default('pending');
            $table->foreignId('owner_user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->string('contact_email', 190);
            $table->string('contact_phone', 30)->nullable();
            $table->text('address')->nullable();
            $table->string('tax_code', 50)->nullable();
            $table->string('timezone', 64)->default('Asia/Ho_Chi_Minh');
            $table->string('locale', 10)->default('vi');
            $table->string('logo_path', 255)->nullable();
            $table->string('custom_domain', 190)->nullable()->unique();
            $table->json('settings_json')->nullable();
            $table->timestamp('approved_at')->nullable();
            $table->timestamp('activated_at')->nullable();
            $table->timestamps();
            $table->softDeletes();

            $table->index('status');
            $table->index('created_at');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('organizations');
    }
};

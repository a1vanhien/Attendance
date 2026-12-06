<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Bang `subscription_quota_overrides` — han muc vượt do to chuc mua them.
 *
 * Hạng mục 3.1 của kế hoạch "Tích hợp thanh toán online & quản lý gói":
 * cột `plans.is_customizable` cho phep to chuc mua them han muc vuot tren
 * goi dang dung (vi du: them 500 thanh vien, them 1.000 MB luu tru).
 *
 * Moi dong la mot han muc da mua, kem `payment_id` de doi soat lai giao
 * dich thanh toan.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('subscription_quota_overrides', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('organization_id')->constrained('organizations')->cascadeOnDelete();
            $table->foreignId('subscription_id')->nullable()->constrained('subscriptions')->nullOnDelete();
            $table->foreignId('payment_id')->nullable()->constrained('payments')->nullOnDelete();

            // Tai nguyen duoc mua them: members | sessions | attempts |
            // ai_recognitions | face_enrollments | storage
            $table->string('resource', 50);

            // Han muc moi sau khi mua them.
            $table->unsignedBigInteger('limit_value')->nullable();

            // So luong da mua them (gia tri tuy chon).
            $table->unsignedBigInteger('amount')->default(0);

            // Don gia tai thoi diem mua (VND).
            $table->decimal('unit_price', 15, 2)->default(0);

            $table->timestamp('starts_at')->nullable();
            $table->timestamp('ends_at')->nullable();
            $table->string('note', 500)->nullable();

            $table->timestamps();

            $table->index(['organization_id', 'resource'], 'sqo_org_resource_idx');
            $table->index(['subscription_id'], 'sqo_subscription_idx');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('subscription_quota_overrides');
    }
};

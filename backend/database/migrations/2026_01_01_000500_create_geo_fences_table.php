<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('geo_fences', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('organization_id')->constrained('organizations')->cascadeOnDelete();
            $table->foreignId('department_id')->nullable()->constrained('departments')->nullOnDelete();
            $table->string('name', 190);
            $table->decimal('latitude', 10, 7);
            $table->decimal('longitude', 10, 7);
            $table->integer('radius_m')->default(150);
            // Ngưỡng độ chính xác GPS tối đa chấp nhận (mét). Độ chính xác
            // yếu hơn ngưỡng này sẽ bị từ chối vì không đủ tin cậy.
            $table->integer('max_accuracy_m')->default(50);
            // Bán kính GPS tối đa cho phép với phiên (mét) — dùng khi phiên
            // không gắn vị trí cụ thể nào.
            $table->boolean('is_default')->default(false);
            $table->boolean('is_active')->default(true);
            $table->string('address', 255)->nullable();
            $table->timestamps();
            $table->softDeletes();

            $table->index(['organization_id', 'is_active'], 'fence_org_active_idx');
            $table->index(['organization_id', 'is_default'], 'fence_org_default_idx');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('geo_fences');
    }
};

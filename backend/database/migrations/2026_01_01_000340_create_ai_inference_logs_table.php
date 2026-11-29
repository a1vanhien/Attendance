<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('ai_inference_logs', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('organization_id')->constrained('organizations')->cascadeOnDelete();
            $table->unsignedBigInteger('member_id')->nullable();
            $table->string('action', 40);
            $table->string('model_name', 50)->nullable();
            $table->boolean('matched')->nullable();
            $table->decimal('similarity', 5, 4)->nullable();
            $table->boolean('liveness_passed')->nullable();
            $table->decimal('quality_score', 5, 4)->nullable();
            $table->string('reason', 60)->nullable();
            $table->integer('latency_ms')->nullable();
            // Chỉ lưu hash, KHÔNG lưu ảnh gốc.
            $table->char('image_hash', 64)->nullable();
            $table->timestamp('created_at')->nullable();

            $table->index(['organization_id', 'created_at'], 'ailog_org_time_idx');
            $table->index(['organization_id', 'action'], 'ailog_org_action_idx');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('ai_inference_logs');
    }
};

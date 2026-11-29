<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('face_templates', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('organization_id')->constrained('organizations')->cascadeOnDelete();
            $table->foreignId('member_id')->constrained('organization_members')->cascadeOnDelete();
            $table->string('model_name', 50)->default('buffalo_l');
            // AES-256-GCM: IV + auth tag + ciphertext.
            $table->binary('embedding');
            $table->unsignedSmallInteger('embedding_size');
            $table->string('image_ref', 255)->nullable();
            $table->decimal('quality_score', 5, 4)->nullable();
            $table->boolean('liveness_passed')->default(false);
            $table->unsignedInteger('version')->default(1);
            $table->boolean('is_active')->default(true);
            $table->timestamps();
            $table->softDeletes();

            $table->index(['organization_id', 'member_id', 'is_active'], 'face_org_member_active_idx');
        });

        Schema::create('face_enrollments', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('organization_id')->constrained('organizations')->cascadeOnDelete();
            $table->foreignId('member_id')->constrained('organization_members')->cascadeOnDelete();
            $table->foreignId('face_template_id')->nullable()->constrained('face_templates')->nullOnDelete();
            $table->enum('status', ['pending', 'processing', 'success', 'failed', 'rejected'])->default('pending');
            $table->decimal('quality_score', 5, 4)->nullable();
            $table->boolean('liveness_passed')->default(false);
            $table->string('model_name', 50)->nullable();
            $table->string('failure_reason', 120)->nullable();
            $table->unsignedInteger('sample_count')->default(0);
            $table->timestamps();

            $table->index(['organization_id', 'member_id'], 'enroll_org_member_idx');
            $table->index(['organization_id', 'status'], 'enroll_org_status_idx');
        });

        Schema::create('biometric_access_logs', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('organization_id')->constrained('organizations')->cascadeOnDelete();
            $table->foreignId('member_id')->nullable()->constrained('organization_members')->nullOnDelete();
            $table->enum('actor_type', ['user', 'member', 'system', 'api'])->default('system');
            $table->unsignedBigInteger('actor_id')->nullable();
            $table->string('action', 100);
            $table->string('ip_address', 45)->nullable();
            $table->string('user_agent', 255)->nullable();
            $table->string('result', 30)->default('success');
            $table->json('metadata_json')->nullable();
            $table->timestamp('created_at')->nullable();

            $table->index(['organization_id', 'created_at'], 'biolog_org_time_idx');
            $table->index(['member_id', 'created_at'], 'biolog_member_time_idx');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('biometric_access_logs');
        Schema::dropIfExists('face_enrollments');
        Schema::dropIfExists('face_templates');
    }
};

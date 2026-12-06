<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('attendance_methods', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('organization_id')->constrained('organizations')->cascadeOnDelete();
            $table->enum('method', ['qr', 'face', 'gps', 'manual']);
            $table->boolean('is_enabled')->default(false);
            $table->boolean('is_default')->default(false);
            $table->json('config_json')->nullable();
            $table->timestamps();

            $table->unique(['organization_id', 'method'], 'method_org_uniq');
        });

        Schema::create('attendance_sessions', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('organization_id')->constrained('organizations')->cascadeOnDelete();
            $table->foreignId('class_id')->nullable()->constrained('classes')->nullOnDelete();
            $table->string('session_code', 12);
            $table->string('title', 190);
            $table->date('session_date');
            $table->dateTime('start_time');
            $table->dateTime('end_time')->nullable();
            $table->integer('late_after_minutes')->default(10);
            // Lưu dạng chuỗi comma-separated ("face,gps") để tương thích cả
            // MySQL lẫn SQLite (SQLite không hỗ trợ kiểu SET).
            $table->string('allowed_methods', 60)->default('face,manual');
            $table->boolean('require_face')->default(false);
            $table->boolean('require_gps')->default(false);
            $table->integer('gps_radius_m')->default(150);
            $table->integer('qr_ttl_seconds')->default(30);
            $table->enum('status', ['scheduled', 'open', 'closed', 'cancelled'])->default('scheduled');
            $table->unsignedBigInteger('created_by');
            $table->timestamp('closed_at')->nullable();
            $table->timestamps();
            $table->softDeletes();

            $table->unique(['organization_id', 'session_code'], 'session_org_code_uniq');
            $table->index(['organization_id', 'class_id'], 'session_org_class_idx');
            $table->index(['organization_id', 'session_date'], 'session_org_date_idx');
            $table->index(['organization_id', 'status'], 'session_org_status_idx');
        });

        Schema::create('attendance_records', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('organization_id')->constrained('organizations')->cascadeOnDelete();
            $table->foreignId('session_id')->constrained('attendance_sessions')->cascadeOnDelete();
            $table->foreignId('member_id')->constrained('organization_members')->cascadeOnDelete();
            $table->enum('status', ['present', 'late', 'absent', 'excused', 'pending'])->default('pending');
            $table->enum('method', ['qr', 'face', 'gps', 'manual'])->nullable();
            $table->decimal('face_similarity', 5, 4)->nullable();
            $table->boolean('liveness_passed')->nullable();
            $table->integer('distance_m')->nullable();
            $table->timestamp('checked_in_at')->nullable();
            $table->enum('source', ['self', 'instructor', 'auto', 'adjustment'])->default('self');
            $table->string('note', 500)->nullable();
            $table->timestamps();

            $table->unique(['session_id', 'member_id'], 'record_session_member_uniq');
            $table->index(['organization_id', 'status'], 'record_org_status_idx');
            $table->index(['organization_id', 'session_id'], 'record_org_session_idx');
            $table->index(['organization_id', 'member_id', 'session_id'], 'record_org_member_session_idx');
            $table->index(['organization_id', 'checked_in_at'], 'record_org_checkedin_idx');
        });

        Schema::create('attendance_record_logs', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('organization_id')->constrained('organizations')->cascadeOnDelete();
            $table->foreignId('record_id')->constrained('attendance_records')->cascadeOnDelete();
            $table->string('from_status', 20)->nullable();
            $table->string('to_status', 20)->nullable();
            $table->enum('changed_by_type', ['user', 'member', 'system', 'api'])->default('system');
            $table->unsignedBigInteger('changed_by')->nullable();
            $table->string('reason', 500)->nullable();
            $table->json('metadata_json')->nullable();
            $table->timestamps();

            $table->index(['record_id', 'created_at'], 'record_log_record_time_idx');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('attendance_record_logs');
        Schema::dropIfExists('attendance_records');
        Schema::dropIfExists('attendance_sessions');
        Schema::dropIfExists('attendance_methods');
    }
};

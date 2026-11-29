<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('adjustment_requests', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('organization_id')->constrained('organizations')->cascadeOnDelete();
            $table->foreignId('record_id')->constrained('attendance_records')->cascadeOnDelete();
            $table->foreignId('member_id')->constrained('organization_members')->cascadeOnDelete();
            $table->enum('requested_status', ['present', 'late', 'absent', 'excused']);
            $table->text('reason');
            $table->enum('status', ['pending', 'approved', 'rejected', 'cancelled'])->default('pending');
            $table->unsignedBigInteger('reviewer_id')->nullable();
            $table->text('review_note')->nullable();
            $table->timestamp('reviewed_at')->nullable();
            $table->timestamps();

            $table->index(['organization_id', 'status'], 'adj_org_status_idx');
            $table->index(['organization_id', 'member_id'], 'adj_org_member_idx');
        });

        Schema::create('adjustment_attachments', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('adjustment_request_id')->constrained('adjustment_requests')->cascadeOnDelete();
            $table->string('path', 255);
            $table->string('mime_type', 100)->nullable();
            $table->unsignedBigInteger('size_bytes')->nullable();
            $table->timestamps();
        });

        Schema::create('notifications', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('organization_id')->constrained('organizations')->cascadeOnDelete();
            $table->foreignId('user_id')->nullable()->constrained('users')->cascadeOnDelete();
            $table->string('type', 60);
            $table->string('title', 190);
            $table->text('body');
            $table->string('action_url', 255)->nullable();
            $table->string('severity', 20)->default('info');
            $table->timestamp('read_at')->nullable();
            $table->json('metadata_json')->nullable();
            $table->timestamps();

            $table->index(['organization_id', 'user_id', 'read_at'], 'notif_org_user_read_idx');
            $table->index(['organization_id', 'created_at'], 'notif_org_time_idx');
        });

        Schema::create('notification_templates', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('organization_id')->nullable()->constrained('organizations')->cascadeOnDelete();
            $table->string('key', 80);
            $table->string('subject', 190);
            $table->text('body');
            $table->string('channel', 30)->default('database');
            $table->boolean('is_active')->default(true);
            $table->timestamps();

            $table->unique(['organization_id', 'key', 'channel'], 'notiftpl_org_key_channel_uniq');
        });

        Schema::create('report_snapshots', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('organization_id')->constrained('organizations')->cascadeOnDelete();
            $table->string('name', 190);
            $table->string('report_type', 80);
            $table->json('filters_json')->nullable();
            $table->json('data_json')->nullable();
            $table->timestamp('generated_at')->nullable();
            $table->timestamps();

            $table->index(['organization_id', 'report_type'], 'snapshot_org_type_idx');
        });

        Schema::create('export_jobs', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('organization_id')->constrained('organizations')->cascadeOnDelete();
            $table->foreignId('user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->string('report_type', 80);
            $table->enum('status', ['pending', 'processing', 'completed', 'failed'])->default('pending');
            $table->json('filters_json')->nullable();
            $table->string('file_path', 255)->nullable();
            $table->string('error_message', 500)->nullable();
            $table->timestamp('completed_at')->nullable();
            $table->timestamps();

            $table->index(['organization_id', 'status'], 'export_org_status_idx');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('export_jobs');
        Schema::dropIfExists('report_snapshots');
        Schema::dropIfExists('notification_templates');
        Schema::dropIfExists('notifications');
        Schema::dropIfExists('adjustment_attachments');
        Schema::dropIfExists('adjustment_requests');
    }
};

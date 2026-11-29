<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('qr_tokens', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('organization_id')->constrained('organizations')->cascadeOnDelete();
            $table->foreignId('session_id')->constrained('attendance_sessions')->cascadeOnDelete();
            $table->char('nonce', 32);
            $table->text('payload');
            $table->char('signature', 64);
            $table->timestamp('issued_at');
            $table->timestamp('expires_at');
            $table->timestamp('used_at')->nullable();
            $table->unsignedBigInteger('used_by_member')->nullable();
            $table->timestamps();

            $table->unique(['organization_id', 'nonce'], 'qr_org_nonce_uniq');
            $table->index(['organization_id', 'session_id', 'expires_at'], 'qr_org_session_exp_idx');
        });

        Schema::create('location_checks', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('organization_id')->constrained('organizations')->cascadeOnDelete();
            $table->foreignId('session_id')->nullable()->constrained('attendance_sessions')->nullOnDelete();
            $table->foreignId('member_id')->nullable()->constrained('organization_members')->nullOnDelete();
            $table->decimal('latitude', 10, 7);
            $table->decimal('longitude', 10, 7);
            $table->integer('accuracy_m')->nullable();
            $table->integer('distance_m')->nullable();
            $table->boolean('within_radius')->default(false);
            $table->boolean('is_mocked')->default(false);
            $table->string('reason', 120)->nullable();
            $table->timestamp('checked_at')->nullable();
            $table->timestamps();

            $table->index(['organization_id', 'member_id'], 'loc_org_member_idx');
            $table->index(['organization_id', 'session_id'], 'loc_org_session_idx');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('location_checks');
        Schema::dropIfExists('qr_tokens');
    }
};

<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('organization_profiles', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('organization_id')->unique()->constrained('organizations')->cascadeOnDelete();
            $table->string('description', 1000)->nullable();
            $table->string('primary_color', 20)->default('#1e3a8a');
            $table->string('secondary_color', 20)->default('#2563eb');
            $table->string('support_email', 190)->nullable();
            $table->string('support_phone', 30)->nullable();
            $table->string('website', 190)->nullable();
            $table->text('attendance_notice')->nullable();
            $table->json('settings_json')->nullable();
            $table->timestamps();
        });

        Schema::create('organization_settings', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('organization_id')->constrained('organizations')->cascadeOnDelete();
            $table->string('key', 120);
            $table->text('value')->nullable();
            $table->string('type', 20)->default('string');
            $table->timestamps();

            $table->unique(['organization_id', 'key'], 'org_setting_key_uniq');
        });

        Schema::create('departments', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('organization_id')->constrained('organizations')->cascadeOnDelete();
            $table->foreignId('parent_id')->nullable()->constrained('departments')->cascadeOnDelete();
            $table->string('code', 50);
            $table->string('name', 190);
            $table->enum('type', ['faculty', 'department', 'division', 'team'])->default('department');
            $table->unsignedBigInteger('leader_member_id')->nullable();
            $table->integer('sort_order')->default(0);
            $table->timestamps();
            $table->softDeletes();

            $table->unique(['organization_id', 'code'], 'dept_org_code_uniq');
            $table->index(['organization_id', 'parent_id'], 'dept_org_parent_idx');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('departments');
        Schema::dropIfExists('organization_settings');
        Schema::dropIfExists('organization_profiles');
    }
};

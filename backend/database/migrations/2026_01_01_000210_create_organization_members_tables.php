<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('organization_members', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('organization_id')->constrained('organizations')->cascadeOnDelete();
            $table->foreignId('user_id')->constrained('users')->cascadeOnDelete();
            $table->string('member_code', 50);
            $table->string('full_name', 190);
            $table->string('email', 190)->nullable();
            $table->string('phone', 30)->nullable();
            $table->enum('member_type', ['student', 'trainee', 'lecturer', 'employee', 'manager', 'other'])->default('student');
            $table->foreignId('department_id')->nullable()->constrained('departments')->nullOnDelete();
            $table->enum('status', ['invited', 'active', 'suspended', 'graduated', 'resigned'])->default('active');
            $table->date('joined_at')->nullable();
            $table->date('dob')->nullable();
            $table->enum('gender', ['male', 'female', 'other', 'unknown'])->default('unknown');
            $table->string('address', 255)->nullable();
            $table->string('avatar_path', 255)->nullable();
            $table->timestamp('face_enrolled_at')->nullable();
            $table->enum('face_status', ['none', 'pending', 'enrolled', 'rejected'])->default('none');
            $table->json('metadata_json')->nullable();
            $table->timestamps();
            $table->softDeletes();

            $table->unique(['organization_id', 'member_code'], 'member_org_code_uniq');
            $table->unique(['organization_id', 'user_id'], 'member_org_user_uniq');
            $table->index(['organization_id', 'department_id'], 'member_org_dept_idx');
            $table->index(['organization_id', 'status'], 'member_org_status_idx');
            $table->index(['organization_id', 'member_type'], 'member_org_type_idx');
            $table->index(['organization_id', 'full_name'], 'member_org_name_idx');
        });

        Schema::create('organization_member_roles', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('member_id')->constrained('organization_members')->cascadeOnDelete();
            $table->foreignId('role_id')->constrained('roles')->cascadeOnDelete();
            $table->timestamp('granted_at')->nullable();
            $table->foreignId('granted_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();

            $table->unique(['member_id', 'role_id'], 'member_role_uniq');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('organization_member_roles');
        Schema::dropIfExists('organization_members');
    }
};

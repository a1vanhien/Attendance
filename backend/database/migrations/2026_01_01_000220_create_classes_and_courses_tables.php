<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('courses', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('organization_id')->constrained('organizations')->cascadeOnDelete();
            $table->foreignId('department_id')->nullable()->constrained('departments')->nullOnDelete();
            $table->string('code', 50);
            $table->string('name', 190);
            $table->text('description')->nullable();
            $table->integer('credit_hours')->nullable();
            $table->enum('type', ['subject', 'course', 'program'])->default('subject');
            $table->boolean('is_active')->default(true);
            $table->timestamps();
            $table->softDeletes();

            $table->unique(['organization_id', 'code'], 'course_org_code_uniq');
            $table->index(['organization_id', 'department_id'], 'course_org_dept_idx');
        });

        Schema::create('classes', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('organization_id')->constrained('organizations')->cascadeOnDelete();
            $table->foreignId('department_id')->nullable()->constrained('departments')->nullOnDelete();
            $table->foreignId('course_id')->nullable()->constrained('courses')->nullOnDelete();
            $table->string('code', 50);
            $table->string('name', 190);
            $table->string('academic_year', 20)->nullable();
            $table->string('term', 50)->nullable();
            $table->unsignedInteger('capacity')->nullable();
            $table->enum('status', ['planning', 'active', 'finished', 'cancelled'])->default('active');
            $table->timestamps();
            $table->softDeletes();

            $table->unique(['organization_id', 'code'], 'class_org_code_uniq');
            $table->index(['organization_id', 'department_id'], 'class_org_dept_idx');
            $table->index(['organization_id', 'course_id'], 'class_org_course_idx');
        });

        Schema::create('class_members', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('class_id')->constrained('classes')->cascadeOnDelete();
            $table->foreignId('member_id')->constrained('organization_members')->cascadeOnDelete();
            $table->enum('role', ['student', 'lecturer', 'assistant'])->default('student');
            $table->timestamp('joined_at')->nullable();
            $table->timestamps();

            $table->unique(['class_id', 'member_id'], 'class_member_uniq');
            $table->index(['member_id'], 'class_member_member_idx');
        });

        Schema::create('teaching_assignments', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('organization_id')->constrained('organizations')->cascadeOnDelete();
            $table->foreignId('class_id')->constrained('classes')->cascadeOnDelete();
            $table->foreignId('member_id')->constrained('organization_members')->cascadeOnDelete();
            $table->date('starts_on')->nullable();
            $table->date('ends_on')->nullable();
            $table->timestamps();

            $table->unique(['class_id', 'member_id'], 'teaching_class_member_uniq');
            $table->index(['organization_id', 'member_id'], 'teaching_org_member_idx');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('teaching_assignments');
        Schema::dropIfExists('class_members');
        Schema::dropIfExists('classes');
        Schema::dropIfExists('courses');
    }
};

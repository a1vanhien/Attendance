<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Gỡ cột `organization_members.member_type`.
 *
 * "Loại thành viên" đã được gộp vào "Vai trò": mỗi vai trò hệ thống mang sẵn
 * `roles.member_kind` (`student` / `teacher` / `staff`), nên cột này thừa.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasColumn('organization_members', 'member_type')) {
            return;
        }

        Schema::table('organization_members', function (Blueprint $table): void {
            $table->dropIndex('member_org_type_idx');
            $table->dropColumn('member_type');
        });
    }

    public function down(): void
    {
        if (! Schema::hasColumn('organization_members', 'member_type')) {
            Schema::table('organization_members', function (Blueprint $table): void {
                $table->enum('member_type', ['student', 'trainee', 'lecturer', 'employee', 'manager', 'other'])
                    ->default('student')
                    ->after('phone');
            });

            Schema::table('organization_members', function (Blueprint $table): void {
                $table->index(['organization_id', 'member_type'], 'member_org_type_idx');
            });
        }
    }
};

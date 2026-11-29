<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Cho phép giáo viên duyệt yêu cầu điều chỉnh nhưng áp dụng một trạng
 * thái KHÁC với trạng thái học sinh đề xuất.
 *
 * `final_status` lưu trạng thái thực sự được áp dụng. Khi khác
 * `requested_status` thì nghĩa là giáo viên đã ĐIỀU CHỈNH.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('adjustment_requests', function (Blueprint $table): void {
            $table->enum('final_status', ['present', 'late', 'absent', 'excused'])
                ->nullable()
                ->after('requested_status');

            $table->index(['organization_id', 'status'], 'adjustment_org_status_idx');
        });
    }

    public function down(): void
    {
        Schema::table('adjustment_requests', function (Blueprint $table): void {
            $table->dropIndex('adjustment_org_status_idx');
            $table->dropColumn('final_status');
        });
    }
};

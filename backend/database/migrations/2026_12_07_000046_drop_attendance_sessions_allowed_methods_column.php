<?php

use App\Support\Database\SchemaHelper;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * C-04 — Xoá cột CSV `attendance_sessions.allowed_methods`.
 *
 * Dữ liệu đã được chuyển sang bảng `attendance_session_methods` ở M-01/M-02.
 * Trước khi xoá, migration tự kiểm tra tính toàn vẹn: mọi phiên phải có
 * đúng số bản ghi con tương ứng với CSV cũ. Nếu lệch → abort, KHÔNG xoá.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasColumn('attendance_sessions', 'allowed_methods')) {
            return;
        }

        // --- Kiểm tra toàn vẹn trước khi xoá ---
        $bad = [];

        foreach (DB::table('attendance_sessions')->select('id', 'allowed_methods')->get() as $row) {
            $csv = array_values(array_filter(array_map('trim', explode(',', (string) $row->allowed_methods))));
            $expected = count($csv);
            $actual = DB::table('attendance_session_methods')
                ->where('attendance_session_id', $row->id)
                ->count();

            if ($expected !== $actual) {
                $bad[] = ['id' => $row->id, 'expected' => $expected, 'actual' => $actual];
            }
        }

        if ($bad !== []) {
            throw new RuntimeException(
                'C-04 abort: attendance_session_methods chưa khớp attendance_sessions.allowed_methods. '
                .'Phải chạy M-02 (backfill) trước. Sai lệch: '
                .json_encode(array_slice($bad, 0, 10))
            );
        }

        // MySQL tự loại index khi drop cột, SQLite thì không → drop trước.
        SchemaHelper::dropIndexesForColumns('attendance_sessions', ['allowed_methods']);

        Schema::table('attendance_sessions', function (Blueprint $table): void {
            $table->dropColumn('allowed_methods');
        });
    }

    public function down(): void
    {
        if (! Schema::hasColumn('attendance_sessions', 'allowed_methods')) {
            Schema::table('attendance_sessions', function (Blueprint $table): void {
                $table->string('allowed_methods', 60)->default('face,gps,manual')->after('late_after_minutes');
            });
        }

        // Khôi phục dữ liệu CSV từ bảng con.
        foreach (DB::table('attendance_sessions')->select('id')->get() as $session) {
            $methods = DB::table('attendance_session_methods')
                ->where('attendance_session_id', $session->id)
                ->orderBy('method')
                ->pluck('method')
                ->implode(',');

            if ($methods !== '') {
                DB::table('attendance_sessions')
                    ->where('id', $session->id)
                    ->update(['allowed_methods' => $methods]);
            }
        }
    }
};

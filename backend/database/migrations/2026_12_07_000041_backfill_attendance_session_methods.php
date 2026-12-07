<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * C-04 — Backfill `attendance_session_methods` từ `attendance_sessions.allowed_methods`.
 *
 * CHỈ INSERT — không đụng dữ liệu cũ. An toàn chạy lại nhiều lần (idempotent).
 */
return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('attendance_session_methods')) {
            return;
        }

        $rows = DB::table('attendance_sessions')
            ->select('id', 'allowed_methods')
            ->whereNotNull('allowed_methods')
            ->where('allowed_methods', '!=', '')
            ->orderBy('id')
            ->get();

        $now = now();
        $insert = [];
        $total = 0;

        foreach ($rows as $row) {
            $methods = array_values(array_filter(array_map(
                'trim',
                explode(',', (string) $row->allowed_methods)
            )));

            foreach ($methods as $method) {
                if (! in_array($method, ['qr', 'face', 'gps', 'manual'], true)) {
                    continue;
                }

                $insert[] = [
                    'attendance_session_id' => $row->id,
                    'method' => $method,
                    'created_at' => $now,
                    'updated_at' => $now,
                ];
                $total++;
            }
        }

        foreach (array_chunk($insert, 500) as $chunk) {
            DB::table('attendance_session_methods')->insert($chunk);
        }

        // Ghi nhận số lượng đã migrate ra log để đối chiếu.
        \Illuminate\Support\Facades\Log::info('C-04 backfill attendance_session_methods', [
            'sessions' => $rows->count(),
            'rows_inserted' => $total,
        ]);
    }

    public function down(): void
    {
        // Backfill thuần → rollback bằng cách xoá những gì đã insert.
        DB::table('attendance_session_methods')->delete();
    }
};

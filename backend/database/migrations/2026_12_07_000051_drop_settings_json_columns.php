<?php

use App\Support\Database\SchemaHelper;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * C-06 — Xoá 2 cột JSON settings (đã backfill sang `organization_settings`).
 *
 *   - `organizations.settings_json`
 *   - `organization_profiles.settings_json`
 *
 * Bảng `organization_settings` (EAV, UK organization_id + key) là nguồn chuẩn.
 * M-04 đã backfill dữ liệu. Migration này kiểm tra lại trước khi xoá:
 * mọi key trong JSON phải có mặt trong bảng EAV.
 */
return new class extends Migration
{
    public function up(): void
    {
        $tables = array_values(array_filter(
            ['organizations', 'organization_profiles'],
            fn (string $t): bool => Schema::hasTable($t) && Schema::hasColumn($t, 'settings_json')
        ));

        if ($tables === []) {
            return;
        }

        $missing = [];

        // `organizations` dùng khoá `id`; `organization_profiles` dùng `organization_id`.
        foreach (['organizations' => 'id', 'organization_profiles' => 'organization_id'] as $table => $orgKey) {
            if (! Schema::hasTable($table) || ! Schema::hasColumn($table, 'settings_json')) {
                continue;
            }

            $rows = DB::table($table)
                ->select($orgKey, 'settings_json')
                ->whereNotNull('settings_json')
                ->where('settings_json', '!=', '')
                ->get();

            foreach ($rows as $row) {
                $decoded = json_decode((string) $row->settings_json, true);

                if (! is_array($decoded)) {
                    continue;
                }

                foreach (array_keys($decoded) as $key) {
                    $exists = DB::table('organization_settings')
                        ->where('organization_id', $row->{$orgKey})
                        ->where('key', $key)
                        ->exists();

                    if (! $exists) {
                        $missing[] = "{$table}[org={$row->{$orgKey}}].{$key}";
                    }
                }
            }
        }

        if ($missing !== []) {
            throw new RuntimeException(
                'C-06 abort: các key settings sau chưa có trong organization_settings: '
                .implode(', ', array_slice($missing, 0, 20))
            );
        }

        foreach ($tables as $table) {
            // MySQL tự loại index khi drop cột, SQLite thì không → drop trước.
            SchemaHelper::dropIndexesForColumns($table, ['settings_json']);

            Schema::table($table, function (Blueprint $table): void {
                $table->dropColumn('settings_json');
            });
        }
    }

    public function down(): void
    {
        Schema::table('organizations', function (Blueprint $table): void {
            if (! Schema::hasColumn('organizations', 'settings_json')) {
                $table->longText('settings_json')->nullable()->after('custom_domain');
            }
        });

        Schema::table('organization_profiles', function (Blueprint $table): void {
            if (! Schema::hasColumn('organization_profiles', 'settings_json')) {
                $table->longText('settings_json')->nullable()->after('attendance_notice');
            }
        });
    }
};

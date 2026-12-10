<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    public function up(): void
    {
        $row = DB::table('app_settings')
            ->where('slug', 'presence-tracking')
            ->first(['value']);
        if (!$row) {
            return;
        }

        $settings = json_decode((string) $row->value, true) ?: [];
        $currentDefaults = [
            (int) ($settings['ping_interval_seconds'] ?? 60),
            (int) ($settings['heartbeat_seconds'] ?? 300),
            (int) ($settings['min_distance_meters'] ?? 25),
        ];
        if ($currentDefaults !== [60, 300, 25]) {
            return;
        }

        $settings['ping_interval_seconds'] = 120;
        $settings['min_distance_meters'] = 50;
        DB::table('app_settings')->where('slug', 'presence-tracking')->update([
            'value' => json_encode($settings),
            'updated_at' => now(),
        ]);
    }

    public function down(): void
    {
        // Keep administrator-selected tracking intervals when rolling back.
    }
};

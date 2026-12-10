<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    public function up(): void
    {
        $row = DB::table('app_settings')->where('slug', 'presence-tracking')->first(['value']);
        if (!$row) return;

        $settings = json_decode((string) $row->value, true) ?: [];
        $wasDefault = in_array([
            (int) ($settings['ping_interval_seconds'] ?? -1),
            (int) ($settings['heartbeat_seconds'] ?? -1),
            (int) ($settings['min_distance_meters'] ?? -1),
        ], [[180, 900, 100], [60, 300, 50]], true);
        if (!$wasDefault) return;

        $settings['ping_interval_seconds'] = 60;
        $settings['heartbeat_seconds'] = 300;
        $settings['min_distance_meters'] = 25;
        DB::table('app_settings')->where('slug', 'presence-tracking')->update([
            'value' => json_encode($settings), 'updated_at' => now(),
        ]);
    }

    public function down(): void
    {
        // Runtime tracking intervals are user-configurable; rollback leaves them intact.
    }
};

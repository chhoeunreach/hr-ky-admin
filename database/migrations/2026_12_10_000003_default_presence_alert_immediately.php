<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    public function up(): void
    {
        $row=DB::table('app_settings')->where('slug','presence-tracking')->first(['value']);
        if (!$row || !$row->value) return;
        $value=json_decode($row->value,true);
        if (!is_array($value) || (int)($value['grace_minutes'] ?? -1)!==10) return;
        // Only adjust the initial seed defaults; preserve any customized Admin settings.
        $default=['signal_lost_minutes'=>15,'ping_interval_seconds'=>60,'heartbeat_seconds'=>300,
            'min_distance_meters'=>50,'respect_approved_leave'=>true,'respect_days_off'=>true,'working_hours_only'=>true];
        foreach ($default as $key=>$expected) if (($value[$key] ?? null)!==$expected) return;
        $value['grace_minutes']=0;
        DB::table('app_settings')->where('slug','presence-tracking')->update(['value'=>json_encode($value),'updated_at'=>now()]);
    }

    public function down(): void
    {
        $row=DB::table('app_settings')->where('slug','presence-tracking')->first(['value']);
        if (!$row || !$row->value) return;
        $value=json_decode($row->value,true);
        if (is_array($value) && (int)($value['grace_minutes'] ?? -1)===0) {
            $value['grace_minutes']=10;
            DB::table('app_settings')->where('slug','presence-tracking')->update(['value'=>json_encode($value),'updated_at'=>now()]);
        }
    }
};

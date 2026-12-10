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
        if (!is_array($value)) return;
        // Preserve Admin customizations. Only replace the original seeded defaults.
        $old=['ping_interval_seconds'=>60,'heartbeat_seconds'=>300,'min_distance_meters'=>50,'signal_lost_minutes'=>15];
        foreach ($old as $key=>$expected) if ((int)($value[$key] ?? -1)!==$expected) return;
        $value['ping_interval_seconds']=180;
        $value['heartbeat_seconds']=900;
        $value['min_distance_meters']=100;
        $value['signal_lost_minutes']=30;
        DB::table('app_settings')->where('slug','presence-tracking')->update(['value'=>json_encode($value),'updated_at'=>now()]);
    }

    public function down(): void
    {
        $row=DB::table('app_settings')->where('slug','presence-tracking')->first(['value']);
        if (!$row || !$row->value) return;
        $value=json_decode($row->value,true);
        if (!is_array($value)) return;
        $new=['ping_interval_seconds'=>180,'heartbeat_seconds'=>900,'min_distance_meters'=>100,'signal_lost_minutes'=>30];
        foreach ($new as $key=>$expected) if ((int)($value[$key] ?? -1)!==$expected) return;
        $value['ping_interval_seconds']=60;
        $value['heartbeat_seconds']=300;
        $value['min_distance_meters']=50;
        $value['signal_lost_minutes']=15;
        DB::table('app_settings')->where('slug','presence-tracking')->update(['value'=>json_encode($value),'updated_at'=>now()]);
    }
};

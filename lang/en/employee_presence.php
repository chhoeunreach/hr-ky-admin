<?php
return [
    'title'=>'Work Zone Presence','enabled'=>'Enable work-hours tracking','status'=>'Status','inside'=>'Inside zone','outside'=>'Outside zone','signal_lost'=>'Signal lost','not_reporting'=>'Not reporting',
    'settings'=>'Presence settings','grace_minutes'=>'Alert after outside for (minutes)','signal_lost_minutes'=>'Signal lost after (minutes)',
    'ping_interval_seconds'=>'Moving update interval (seconds)','heartbeat_seconds'=>'Stationary heartbeat (seconds)',
    'min_distance_meters'=>'Minimum movement (meters)','history_retention_days'=>'Keep map history for (days)','respect_approved_leave'=>'Pause during approved leave',
    'respect_days_off'=>'Pause on weekly days off and holidays','working_hours_only'=>'Track only during assigned work hours',
    'save'=>'Save','events'=>'Today’s events','distance'=>'Distance / radius','last_seen'=>'Last location','map'=>'Map','none'=>'No data yet',
    'hint'=>'Set the radius in Branch. Live-map defaults: report about every minute after 25m of movement and send a stationary heartbeat every 5 minutes. Adjust these above to balance freshness and battery use. Tell employees before enabling. Configure Telegram under Telegram Rules.',
];

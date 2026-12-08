<?php

namespace App\Console\Commands;

use App\Services\Attendance\PresenceService;
use Illuminate\Console\Command;

class PresenceSweepCommand extends Command
{
    protected $signature = 'presence:sweep';

    protected $description = 'Alert employees outside the work zone past the grace period and phones that stopped reporting during work hours.';

    public function handle(PresenceService $presence): int
    {
        $counts = $presence->sweep();
        $this->info(sprintf(
            'Outside alerts: %d, signal lost alerts: %d, closed shifts: %d',
            $counts['outside_alerts'],
            $counts['signal_lost_alerts'],
            $counts['closed'],
        ));

        return self::SUCCESS;
    }
}

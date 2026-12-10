<?php

namespace App\Console\Commands;

use App\Services\Attendance\PresenceService;
use Illuminate\Console\Command;

class PresenceSweepCommand extends Command
{
    protected $signature='presence:sweep';
    protected $description='Notify Telegram when employee presence location signals are lost.';
    public function handle(PresenceService $presence): int
    {
        $counts=$presence->sweep();
        $this->info('Outside alerts: '.$counts['outside_alerts'].'; signal lost alerts: '.$counts['signal_lost_alerts']);
        return self::SUCCESS;
    }
}

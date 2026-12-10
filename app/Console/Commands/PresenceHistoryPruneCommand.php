<?php

namespace App\Console\Commands;

use App\Models\EmployeePresenceLocation;
use App\Services\Attendance\PresenceService;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Schema;

class PresenceHistoryPruneCommand extends Command
{
    protected $signature = 'presence:prune-history';
    protected $description = 'Delete employee location history past its configured retention period.';

    public function handle(PresenceService $presence): int
    {
        if (!Schema::hasTable('employee_presence_locations')) {
            $this->warn('Location history table is not installed yet.');
            return self::SUCCESS;
        }

        $days = $presence->settings()['history_retention_days'];
        $deleted = EmployeePresenceLocation::where('recorded_at', '<', now()->subDays($days))->delete();
        $this->info("Deleted {$deleted} location points older than {$days} days.");

        return self::SUCCESS;
    }
}

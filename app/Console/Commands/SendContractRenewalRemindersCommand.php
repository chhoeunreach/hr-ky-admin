<?php

namespace App\Console\Commands;

use App\Services\ContractRenewalService;
use Illuminate\Console\Command;

class SendContractRenewalRemindersCommand extends Command
{
    protected $signature = 'contract-renewals:send-reminders';

    protected $description = 'Send daily reminders for expiring employment contracts and upcoming HR renewal meetings';

    public function handle(ContractRenewalService $service): int
    {
        $summary = $service->sendDailyReminders();

        $this->info(sprintf(
            'Processed contract renewal reminders (expiring: %d, meeting reminders: %d).',
            $summary['expiring_count'],
            $summary['meeting_reminders']
        ));

        return self::SUCCESS;
    }
}

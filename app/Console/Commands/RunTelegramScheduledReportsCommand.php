<?php

namespace App\Console\Commands;

use App\Models\TelegramReportSchedule;
use App\Services\Telegram\TelegramScheduledReportBuilder;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;
use Throwable;

class RunTelegramScheduledReportsCommand extends Command
{
    protected $signature = 'telegram:run-scheduled-reports {--force-id= : Send this schedule ID now, ignoring its timing}';

    protected $description = 'Send dynamic Telegram scheduled reports that are due';

    public function handle(): int
    {
        $now = now()->startOfMinute();
        $forceId = $this->option('force-id');

        $query = TelegramReportSchedule::query();

        if ($forceId !== null && $forceId !== '') {
            $query->whereKey((int) $forceId);
        } else {
            $query->active();
        }

        $schedules = $query->orderBy('id')->get();

        if ($forceId && $schedules->isEmpty()) {
            $this->error("Schedule #{$forceId} not found.");

            return self::FAILURE;
        }

        $sent = 0;
        $failed = 0;

        foreach ($schedules as $schedule) {
            if (!$forceId && !$schedule->isDueAt($now)) {
                continue;
            }

            try {
                $result = $this->dispatchSchedule($schedule);

                if ($result === false) {
                    throw new \RuntimeException('Report builder returned false.');
                }

                // sendSchedule() returns ['sent' => int, 'failed' => int, 'errors' => array].
                if (is_array($result)) {
                    $sentCount = (int) ($result['sent'] ?? 0);
                    $failedCount = (int) ($result['failed'] ?? 0);

                    if ($sentCount === 0 || $failedCount > 0) {
                        $errors = array_map(
                            fn ($err) => is_array($err) ? ($err['error'] ?? json_encode($err)) : (string) $err,
                            (array) ($result['errors'] ?? [])
                        );

                        throw new \RuntimeException($errors
                            ? implode(' | ', $errors)
                            : 'No active Telegram channel received the report.');
                    }
                }

                $this->recordResult($schedule, $now, TelegramReportSchedule::STATUS_SUCCESS, null);
                $sent++;
                $this->info("Sent schedule #{$schedule->id} ({$schedule->name}).");
            } catch (Throwable $e) {
                $this->recordResult($schedule, $now, TelegramReportSchedule::STATUS_FAILED, $e->getMessage());
                $failed++;
                $this->error("Schedule #{$schedule->id} failed: {$e->getMessage()}");

                Log::error('Telegram scheduled report failed', [
                    'schedule_id' => $schedule->id,
                    'report_type' => $schedule->report_type,
                    'error' => $e->getMessage(),
                ]);
            }
        }

        if ($sent || $failed || $forceId) {
            $this->line("Done. Sent: {$sent}, failed: {$failed}.");
        }

        return $failed > 0 && $forceId ? self::FAILURE : self::SUCCESS;
    }

    /**
     * @return mixed
     */
    protected function dispatchSchedule(TelegramReportSchedule $schedule)
    {
        if (!class_exists(TelegramScheduledReportBuilder::class)) {
            throw new \RuntimeException('TelegramScheduledReportBuilder service is not available.');
        }

        $builder = app(TelegramScheduledReportBuilder::class);

        if (method_exists($builder, 'buildAndSend')) {
            return $builder->buildAndSend($schedule);
        }

        if (method_exists($builder, 'sendSchedule')) {
            return $builder->sendSchedule($schedule);
        }

        throw new \RuntimeException('TelegramScheduledReportBuilder has no buildAndSend()/sendSchedule() method.');
    }

    protected function recordResult(TelegramReportSchedule $schedule, $now, string $status, ?string $error): void
    {
        try {
            // Use a query update so model events / stale attributes cannot interfere.
            TelegramReportSchedule::query()->whereKey($schedule->id)->update([
                'last_sent_at' => $now,
                'last_status' => $status,
                'last_error' => $error !== null ? Str::limit($error, 2000) : null,
                'updated_at' => now(),
            ]);
        } catch (Throwable $e) {
            Log::error('Failed to update Telegram schedule status', [
                'schedule_id' => $schedule->id,
                'error' => $e->getMessage(),
            ]);
        }
    }
}

<?php

namespace App\Console\Commands;

use App\Models\FlashView;
use App\Models\User;
use App\Services\Community\FlashViewAlert;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Throwable;

class SendBirthdayNotification extends Command
{
    protected $signature = 'command:birthday-notification';
    protected $description = 'Publish and alert employees using enabled automatic birthday Flash Views';

    public function handle(FlashViewAlert $alerts): int
    {
        $today = now();
        $failed = false;
        $templates = FlashView::withinActiveWindow()
            ->where('is_birthday_template', true)
            ->whereNotNull('birthday_company_id');

        foreach ($templates->lazyById() as $template) {
            $employees = User::withoutGlobalScopes()
                ->where('company_id', $template->birthday_company_id)
                ->whereNull('deleted_at')
                ->where('status', 'verified')
                ->where('is_active', true)
                ->whereMonth('dob', $today->month)
                ->whereDay('dob', $today->day)
                ->select(['id', 'name', 'company_id', 'role_id', 'branch_id', 'department_id'])
                ->lazyById(100);

            foreach ($employees as $employee) {
                if (!$template->visibleTo($employee)) {
                    continue;
                }

                try {
                    $key = implode(':', [$template->id, $template->birthday_company_id, $employee->id, $today->toDateString()]);
                    $attributes = [
                        'birthday_company_id' => $template->birthday_company_id,
                        'title' => mb_substr(str_replace('{name}', $employee->name, $template->title), 0, 180),
                        'body' => str_replace('{name}', $employee->name, $template->body ?? ''),
                        'media_type' => $template->media_type,
                        'media_url' => $template->media_url,
                        'link_url' => $template->link_url,
                        'link_label' => $template->link_label,
                        'role_ids' => $template->role_ids,
                        'branch_ids' => $template->branch_ids,
                        'department_ids' => $template->department_ids,
                        'employee_ids' => $template->employee_ids,
                        'priority' => $template->priority,
                        'display_policy' => 'once',
                        'is_active' => true,
                        'starts_at' => $today,
                        'ends_at' => $today->copy()->addDay()->startOfDay(),
                    ];
                    $flash = DB::transaction(function () use ($key, $attributes, $template) {
                        $flash = FlashView::firstOrCreate(['birthday_occurrence_key' => $key], $attributes);
                        if ($flash->wasRecentlyCreated && $flash->media_type === 'slideshow') {
                            $flash->slides()->createMany($template->slides()
                                ->get(['position', 'media_url'])->toArray());
                        }

                        return $flash;
                    });

                    if ($flash->wasRecentlyCreated) {
                        $delivery = $alerts->send($flash);
                        if ($delivery['failed'] > 0) {
                            $failed = true;
                            Log::warning('Birthday Flash View push delivery failed', ['flash_view_id' => $flash->id] + $delivery);
                        }
                    }
                } catch (Throwable $error) {
                    report($error);
                    $failed = true;
                }
            }
        }

        return $failed ? self::FAILURE : self::SUCCESS;
    }
}

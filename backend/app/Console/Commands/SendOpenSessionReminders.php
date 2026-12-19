<?php

namespace App\Console\Commands;

use App\Services\OpenSessionReminderService;
use Illuminate\Console\Command;

class SendOpenSessionReminders extends Command
{
    protected $signature = 'ojt:send-open-session-reminders';

    protected $description = 'Queue reminder emails for open attendance sessions past shift end.';

    public function handle(OpenSessionReminderService $reminders): int
    {
        $count = $reminders->sendDueReminders();
        $this->info("Queued {$count} open-session reminder(s).");

        return self::SUCCESS;
    }
}

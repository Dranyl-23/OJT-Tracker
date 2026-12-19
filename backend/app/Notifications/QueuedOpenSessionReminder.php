<?php

namespace App\Notifications;

use App\Support\AuthMailBuilder;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

class QueuedOpenSessionReminder extends Notification implements ShouldQueue
{
    use Queueable;

    public int $tries = 3;

    public int $timeout = 30;

    /** @var array<int, int> */
    public array $backoff = [10, 30, 60];

    public function __construct(
        public readonly string $timeInLocal,
        public readonly string $shiftEndLocal,
        public readonly string $attendanceUrl,
    ) {
        $this->afterCommit();
    }

    /**
     * @return array<int, string>
     */
    public function via(object $notifiable): array
    {
        return ['mail'];
    }

    public function toMail(object $notifiable): MailMessage
    {
        return AuthMailBuilder::openSessionReminder(
            $notifiable,
            $this->timeInLocal,
            $this->shiftEndLocal,
            $this->attendanceUrl,
        );
    }
}

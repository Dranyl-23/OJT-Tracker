<?php

namespace App\Notifications;

use App\Support\AuthMailBuilder;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

class QueuedDtrVerificationCompleted extends Notification implements ShouldQueue
{
    use Queueable;

    public int $tries = 3;

    public int $timeout = 30;

    /** @var array<int, int> */
    public array $backoff = [10, 30, 60];

    public function __construct(
        public readonly string $recipientName,
        public readonly string $traineeName,
        public readonly string $decision,
        public readonly string $referenceCode,
        public readonly string $fromDate,
        public readonly string $toDate,
        public readonly string $reviewerName,
        public readonly string $reviewerTitle,
        public readonly ?string $reviewerRemarks,
        public readonly string $actionUrl,
        public readonly bool $isSupervisorCopy = false,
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
        return AuthMailBuilder::dtrVerificationCompleted(
            recipientName: $this->recipientName,
            traineeName: $this->traineeName,
            decision: $this->decision,
            referenceCode: $this->referenceCode,
            fromDate: $this->fromDate,
            toDate: $this->toDate,
            reviewerName: $this->reviewerName,
            reviewerTitle: $this->reviewerTitle,
            reviewerRemarks: $this->reviewerRemarks,
            actionUrl: $this->actionUrl,
            isSupervisorCopy: $this->isSupervisorCopy,
        );
    }
}

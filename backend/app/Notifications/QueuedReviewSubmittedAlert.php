<?php

namespace App\Notifications;

use App\Support\AuthMailBuilder;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

class QueuedReviewSubmittedAlert extends Notification implements ShouldQueue
{
    use Queueable;

    public int $tries = 3;

    public int $timeout = 30;

    /** @var array<int, int> */
    public array $backoff = [10, 30, 60];

    public function __construct(
        public readonly int $reviewId,
        public readonly int $rating,
        public readonly string $displayName,
        public readonly ?string $displayContext,
        public readonly ?string $headline,
        public readonly string $body,
        public readonly string $authorEmail,
        public readonly bool $isEdit,
        public readonly string $approveUrl,
        public readonly string $rejectUrl,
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
        return AuthMailBuilder::reviewModerationAlert(
            reviewId: $this->reviewId,
            rating: $this->rating,
            displayName: $this->displayName,
            displayContext: $this->displayContext,
            headline: $this->headline,
            body: $this->body,
            authorEmail: $this->authorEmail,
            isEdit: $this->isEdit,
            approveUrl: $this->approveUrl,
            rejectUrl: $this->rejectUrl,
        );
    }
}

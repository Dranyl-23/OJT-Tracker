<?php

namespace App\Notifications;

use App\Support\AuthMailBuilder;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

class QueuedSupervisorVerificationInvite extends Notification implements ShouldQueue
{
    use Queueable;

    public int $tries = 3;

    public int $timeout = 30;

    /** @var array<int, int> */
    public array $backoff = [10, 30, 60];

    public function __construct(
        public readonly string $traineeName,
        public readonly ?string $supervisorName,
        public readonly string $referenceCode,
        public readonly string $fromDate,
        public readonly string $toDate,
        public readonly int $sessionsCount,
        public readonly int $renderedMinutes,
        public readonly string $verificationUrl,
        public readonly string $expiresLabel,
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
        return AuthMailBuilder::supervisorVerificationInvite(
            traineeName: $this->traineeName,
            supervisorName: $this->supervisorName,
            referenceCode: $this->referenceCode,
            fromDate: $this->fromDate,
            toDate: $this->toDate,
            sessionsCount: $this->sessionsCount,
            renderedMinutes: $this->renderedMinutes,
            verificationUrl: $this->verificationUrl,
            expiresLabel: $this->expiresLabel,
        );
    }
}

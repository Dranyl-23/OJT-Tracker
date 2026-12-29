<?php

namespace App\Support;

use Illuminate\Notifications\Messages\MailMessage;

class AuthMailBuilder
{
    public static function verifyEmail(object $notifiable, string $url): MailMessage
    {
        $expireMinutes = max(5, (int) config('auth.verification.expire', 60));
        $recipientName = self::recipientFirstName($notifiable);

        return self::build(
            subject: 'Verify your email · '.config('app.name', 'OJT Duty Hours Tracker'),
            preheader: 'Confirm your email address to unlock your OJT Duty Hours Tracker dashboard.',
            eyebrow: 'Account verification',
            headline: 'Verify your email.',
            recipientName: $recipientName,
            bodyLines: [
                'Thanks for registering with OJT Duty Hours Tracker. Confirm your email address below to activate your account and begin logging your internship hours.',
            ],
            actionText: 'Verify email address',
            actionUrl: $url,
            callout: "This verification link expires in {$expireMinutes} minutes. If you didn't create an account, you can safely ignore this message.",
        );
    }

    public static function resetPasswordUrl(object $notifiable, string $token): string
    {
        $frontend = rtrim((string) config('app.frontend_url'), '/');
        $email = method_exists($notifiable, 'getEmailForPasswordReset')
            ? $notifiable->getEmailForPasswordReset()
            : '';

        return $frontend.'/reset-password?'.http_build_query([
            'token' => $token,
            'email' => $email,
        ]);
    }

    public static function resetPassword(object $notifiable, string $url): MailMessage
    {
        $passwordBroker = (string) config('auth.defaults.passwords', 'users');
        $expireMinutes = max(5, (int) config("auth.passwords.{$passwordBroker}.expire", 60));
        $recipientName = self::recipientFirstName($notifiable);

        return self::build(
            subject: 'Reset your password · '.config('app.name', 'OJT Duty Hours Tracker'),
            preheader: 'Use this one-time link to choose a new password for OJT Duty Hours Tracker.',
            eyebrow: 'Password recovery',
            headline: 'Reset your password.',
            recipientName: $recipientName,
            bodyLines: [
                'We received a request to reset the password for your OJT Duty Hours Tracker account. Click the button below to choose a new password.',
            ],
            actionText: 'Choose new password',
            actionUrl: $url,
            callout: "This reset link expires in {$expireMinutes} minutes and can only be used once. If you didn't ask to reset your password, no further action is needed.",
        );
    }

    public static function openSessionReminder(
        object $notifiable,
        string $timeInLocal,
        string $shiftEndLocal,
        string $attendanceUrl,
    ): MailMessage {
        $recipientName = self::recipientFirstName($notifiable);

        return self::build(
            subject: 'Reminder: Time out your active session · '.config('app.name', 'OJT Duty Hours Tracker'),
            preheader: 'Your scheduled shift has ended and your OJT duty session is still open.',
            eyebrow: 'Attendance reminder',
            headline: 'Still on duty?',
            recipientName: $recipientName,
            bodyLines: [
                "Your duty session that started at {$timeInLocal} is still open past your scheduled shift end ({$shiftEndLocal}).",
                'If your shift has already finished, open the Attendance page to end any active break and record your Time Out — or request a correction later if you forgot to clock out on time.',
            ],
            actionText: 'Open attendance log',
            actionUrl: $attendanceUrl,
            callout: 'You can adjust or turn off open-session reminders anytime in Profile settings.',
        );
    }

    public static function reviewModerationAlert(
        int $reviewId,
        int $rating,
        string $displayName,
        ?string $displayContext,
        ?string $headline,
        string $body,
        string $authorEmail,
        bool $isEdit,
        string $approveUrl,
        string $rejectUrl,
    ): MailMessage {
        $stars = str_repeat('★', max(1, min(5, $rating))).str_repeat('☆', max(0, 5 - max(1, min(5, $rating))));
        $verb = $isEdit ? 'Updated' : 'New';
        $byline = $displayContext ? "{$displayName} ({$displayContext})" : $displayName;
        $lines = [
            "{$verb} user review #{$reviewId} submitted by {$byline} ({$authorEmail}) — {$stars} ({$rating}/5).",
        ];

        if (is_string($headline) && trim($headline) !== '') {
            $lines[] = 'Headline: "'.trim($headline).'"';
        }

        $lines[] = '"'.$body.'"';

        return self::build(
            subject: "{$verb} review ({$rating}/5) · ".config('app.name', 'OJT Duty Hours Tracker'),
            preheader: "{$byline} submitted a {$rating}/5 review waiting for your approval.",
            eyebrow: 'Review moderation',
            headline: "{$verb} intern review waiting.",
            recipientName: 'Operator',
            bodyLines: $lines,
            actionText: 'Approve & publish',
            actionUrl: $approveUrl,
            callout: 'These signed moderation links expire in 7 days. You can also manage reviews anytime from the server with: php artisan ojt:reviews',
            secondaryActionText: 'Hide review',
            secondaryActionUrl: $rejectUrl,
        );
    }

    /**
     * @param  array<int, string>  $bodyLines
     */
    private static function build(
        string $subject,
        string $preheader,
        string $eyebrow,
        string $headline,
        string $recipientName,
        array $bodyLines,
        string $actionText,
        string $actionUrl,
        string $callout,
        ?string $secondaryActionText = null,
        ?string $secondaryActionUrl = null,
    ): MailMessage {
        return (new MailMessage)
            ->subject($subject)
            ->action($actionText, $actionUrl)
            ->view(['html' => 'emails.auth', 'text' => 'emails.auth_text'], [
                'subject' => $subject,
                'preheader' => $preheader,
                'eyebrow' => $eyebrow,
                'headline' => $headline,
                'recipientName' => $recipientName,
                'bodyLines' => $bodyLines,
                'actionText' => $actionText,
                'actionUrl' => $actionUrl,
                'secondaryActionText' => $secondaryActionText,
                'secondaryActionUrl' => $secondaryActionUrl,
                'callout' => $callout,
            ]);
    }

    private static function recipientFirstName(object $notifiable): string
    {
        $name = isset($notifiable->name) && is_string($notifiable->name)
            ? trim($notifiable->name)
            : '';

        if ($name === '') {
            return 'there';
        }

        $parts = preg_split('/\s+/', $name);

        return $parts[0] ?: $name;
    }
}

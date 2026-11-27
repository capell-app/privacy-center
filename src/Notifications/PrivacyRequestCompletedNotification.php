<?php

declare(strict_types=1);

namespace Capell\PrivacyCenter\Notifications;

use Capell\PrivacyCenter\Enums\PrivacyRequestType;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

/**
 * Tells the person who confirmed a public request that it is finished. The wording depends only on
 * the request type and reference, never on whether an account or any personal data was found, so
 * the message cannot be used to learn whether an address is known. The one exception is an erasure that had to
 * keep records under a legal hold: the person who asked is told some records are kept until the hold ends.
 */
final class PrivacyRequestCompletedNotification extends Notification
{
    public function __construct(
        public readonly string $reference,
        public readonly PrivacyRequestType $type,
        public readonly bool $retainedUnderHold = false,
    ) {}

    /** @return list<string> */
    public function via(object $notifiable): array
    {
        return ['mail'];
    }

    public function toMail(object $notifiable): MailMessage
    {
        $message = (new MailMessage)
            ->subject((string) __('capell-privacy-center::privacy.public.request_intake.completed_email.subject'))
            ->line((string) __('capell-privacy-center::privacy.public.request_intake.completed_email.intro', [
                'type' => (string) __('capell-privacy-center::privacy.public.request_intake.types.' . $this->type->value),
                'reference' => $this->reference,
            ]))
            ->line((string) __('capell-privacy-center::privacy.public.request_intake.completed_email.outcome.' . match ($this->type) {
                PrivacyRequestType::Delete => 'delete',
                PrivacyRequestType::Access, PrivacyRequestType::Export => 'copy',
                default => 'other',
            }));

        // Some records were kept under a legal hold. The person is told so, never which records or why.
        if ($this->retainedUnderHold) {
            $message->line((string) __('capell-privacy-center::privacy.public.request_intake.completed_email.retained_under_hold'));
        }

        return $message->line((string) __('capell-privacy-center::privacy.public.request_intake.completed_email.questions'));
    }
}

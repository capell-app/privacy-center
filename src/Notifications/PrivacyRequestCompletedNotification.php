<?php

declare(strict_types=1);

namespace Capell\PrivacyCenter\Notifications;

use Capell\PrivacyCenter\Enums\PrivacyRequestType;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

/**
 * Tells the person who confirmed a public request that it is finished. The wording depends only on
 * the request type and reference, never on whether an account or any personal data was found, so
 * the message cannot be used to learn whether an address is known.
 */
final class PrivacyRequestCompletedNotification extends Notification
{
    public function __construct(
        public readonly string $reference,
        public readonly PrivacyRequestType $type,
    ) {}

    /** @return list<string> */
    public function via(object $notifiable): array
    {
        return ['mail'];
    }

    public function toMail(object $notifiable): MailMessage
    {

        return (new MailMessage)
            ->subject((string) __('capell-privacy-center::privacy.public.request_intake.completed_email.subject'))
            ->line((string) __('capell-privacy-center::privacy.public.request_intake.completed_email.intro', [
                'type' => (string) __('capell-privacy-center::privacy.public.request_intake.types.' . $this->type->value),
                'reference' => $this->reference,
            ]))
            ->line((string) __('capell-privacy-center::privacy.public.request_intake.completed_email.outcome.' . match ($this->type) {
                PrivacyRequestType::Delete => 'delete',
                PrivacyRequestType::Access, PrivacyRequestType::Export => 'copy',
                default => 'other',
            }))
            ->line((string) __('capell-privacy-center::privacy.public.request_intake.completed_email.questions'));
    }
}

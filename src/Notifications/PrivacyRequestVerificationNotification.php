<?php

declare(strict_types=1);

namespace Capell\PrivacyCenter\Notifications;

use Capell\PrivacyCenter\Enums\PrivacyRequestType;
use Carbon\CarbonInterface;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

/**
 * Sent to the address a visitor entered, so only someone who controls it can confirm the request.
 */
final class PrivacyRequestVerificationNotification extends Notification
{
    public function __construct(
        public readonly string $reference,
        public readonly PrivacyRequestType $type,
        public readonly string $url,
        public readonly CarbonInterface $expiresAt,
    ) {}

    /** @return list<string> */
    public function via(object $notifiable): array
    {
        return ['mail'];
    }

    public function toMail(object $notifiable): MailMessage
    {

        return (new MailMessage)
            ->subject((string) __('capell-privacy-center::privacy.public.request_intake.email.subject'))
            ->line((string) __('capell-privacy-center::privacy.public.request_intake.email.intro', [
                'type' => (string) __('capell-privacy-center::privacy.public.request_intake.types.' . $this->type->value),
                'reference' => $this->reference,
            ]))
            ->action((string) __('capell-privacy-center::privacy.public.request_intake.email.action'), $this->url)
            ->line((string) __('capell-privacy-center::privacy.public.request_intake.email.expires', ['time' => $this->expiresAt->toDayDateTimeString()]))
            ->line((string) __('capell-privacy-center::privacy.public.request_intake.email.ignore'));
    }
}

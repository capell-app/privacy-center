<?php

declare(strict_types=1);

namespace Capell\PrivacyCenter\Notifications;

use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

/**
 * One digest for the people who handle privacy requests. It names references, types and
 * deadlines only: the requester's email address and any request details stay in the admin.
 */
final class PrivacyRequestsOverdueNotification extends Notification
{
    /**
     * @param  list<array{reference: string, type: string, due_at: string}>  $requests
     */
    public function __construct(public readonly array $requests) {}

    /** @return list<string> */
    public function via(object $notifiable): array
    {
        return ['mail'];
    }

    public function toMail(object $notifiable): MailMessage
    {
        $message = (new MailMessage)
            ->subject((string) trans_choice('capell-privacy-center::privacy.commands.notify_overdue.email.subject', count($this->requests), ['count' => count($this->requests)]))
            ->line((string) __('capell-privacy-center::privacy.commands.notify_overdue.email.intro'));

        foreach ($this->requests as $request) {
            $message->line((string) __('capell-privacy-center::privacy.commands.notify_overdue.email.item', $request));
        }

        return $message->line((string) __('capell-privacy-center::privacy.commands.notify_overdue.email.next_step'));
    }
}

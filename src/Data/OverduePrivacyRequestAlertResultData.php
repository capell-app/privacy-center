<?php

declare(strict_types=1);

namespace Capell\PrivacyCenter\Data;

use Spatie\LaravelData\Data;

final class OverduePrivacyRequestAlertResultData extends Data
{
    public function __construct(
        // Overdue requests included in the alert that was sent.
        public readonly int $requests,
        public readonly int $recipients,
        // Overdue requests found but not announced because nobody is configured to receive the alert.
        public readonly int $unannounced = 0,
        // Recipients whose digest could not be delivered; the others were unaffected.
        public readonly int $failedRecipients = 0,
        // Overdue requests with recipients, none of which received the digest; tried again next run.
        public readonly int $unsent = 0,
    ) {}
}

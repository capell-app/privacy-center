<?php

declare(strict_types=1);

namespace Capell\PrivacyCenter\Console\Commands;

use Capell\PrivacyCenter\Actions\NotifyOverduePrivacyRequestsAction;
use Illuminate\Console\Command;

final class NotifyOverduePrivacyRequestsCommand extends Command
{
    protected $signature = 'privacy:notify-overdue';

    protected $description = 'Email a digest of privacy requests past their deadline: global recipients see every site, a site contact sees only that site.';

    public function handle(): int
    {
        $result = NotifyOverduePrivacyRequestsAction::run();

        if ($result->unannounced > 0) {
            // Exits 0 so the scheduler does not fail daily; the action has also logged a warning.
            $this->components->warn((string) __('capell-privacy-center::privacy.commands.notify_overdue.no_recipients', ['count' => $result->unannounced]));
        }

        if ($result->failedRecipients > 0) {
            // A rejected address alone does not fail the run, but an overdue request that reached nobody does (below); the log names each address.
            $this->components->warn((string) __('capell-privacy-center::privacy.commands.notify_overdue.failed_recipients', [
                'count' => $result->failedRecipients,
                'unsent' => $result->unsent,
            ]));
        }

        $this->components->info((string) __('capell-privacy-center::privacy.commands.notify_overdue.summary', [
            'requests' => $result->requests,
            'recipients' => $result->recipients,
        ]));

        // Exit policy: fail when at least one overdue request reached no recipient at all (for example
        // rotated mail credentials), so the schedule and error reporting show it. Succeed when every
        // request reached someone, even if some addresses were rejected, or when none has a recipient yet.
        return $result->unsent > 0 ? self::FAILURE : self::SUCCESS;
    }
}

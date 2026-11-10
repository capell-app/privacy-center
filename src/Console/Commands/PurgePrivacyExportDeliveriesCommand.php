<?php

declare(strict_types=1);

namespace Capell\PrivacyCenter\Console\Commands;

use Capell\PrivacyCenter\Actions\PurgePrivacyExportDeliveriesAction;
use Illuminate\Console\Command;

final class PurgePrivacyExportDeliveriesCommand extends Command
{
    protected $signature = 'privacy:purge-export-deliveries';

    protected $description = 'Delete the files behind expired, used or revoked privacy export download links.';

    public function handle(): int
    {
        $this->components->info((string) __('capell-privacy-center::privacy.commands.purge_export_deliveries.summary', [
            'count' => PurgePrivacyExportDeliveriesAction::run(),
        ]));

        return self::SUCCESS;
    }
}

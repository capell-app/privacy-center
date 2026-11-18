<?php

declare(strict_types=1);

namespace Capell\PrivacyCenter\Console\Commands;

use Capell\PrivacyCenter\Actions\ScanConsentScriptsAction;
use Capell\PrivacyCenter\Data\ConsentScriptFindingData;
use Illuminate\Console\Command;

final class ScanConsentScriptsCommand extends Command
{
    protected $signature = 'privacy:scan-consent-scripts
        {--path=* : A template directory or file to scan instead of the configured paths}
        {--json : Output the inventory as JSON}';

    protected $description = 'List third-party scripts and frames in templates and whether each waits for consent.';

    public function handle(): int
    {
        $paths = array_values(array_filter((array) $this->option('path'), is_string(...)));
        $inventory = ScanConsentScriptsAction::run($paths === [] ? null : $paths);
        $needAttention = $inventory->needingAttention();

        if ($this->option('json') === true) {
            $this->line(json_encode($inventory->toArray(), JSON_PRETTY_PRINT | JSON_THROW_ON_ERROR));

            return $needAttention === [] ? self::SUCCESS : self::FAILURE;
        }

        if ($inventory->findings !== []) {
            $this->table(
                array_map(static fn (string $column): string => (string) __('capell-privacy-center::privacy.commands.scan_consent_scripts.columns.' . $column), ['location', 'element', 'host', 'consent', 'status']),
                array_map(static fn (ConsentScriptFindingData $finding): array => [
                    $finding->file . ':' . $finding->line,
                    $finding->element,
                    $finding->host ?? (string) __('capell-privacy-center::privacy.commands.scan_consent_scripts.dynamic_host'),
                    $finding->consent ?? '-',
                    (string) __('capell-privacy-center::privacy.commands.scan_consent_scripts.status.' . self::status($finding)),
                ], $inventory->findings),
            );
        }

        $this->components->info((string) __('capell-privacy-center::privacy.commands.scan_consent_scripts.summary', [
            'files' => $inventory->filesScanned,
            'found' => count($inventory->findings),
            'attention' => count($needAttention),
        ]));

        return $needAttention === [] ? self::SUCCESS : self::FAILURE;
    }

    private static function status(ConsentScriptFindingData $finding): string
    {
        return match (true) {
            ! $finding->deferred => 'loads_at_once',
            $finding->consent === null || ! $finding->knownConsent => 'unknown_category',
            default => 'waits_for_consent',
        };
    }
}

<?php

declare(strict_types=1);

namespace Capell\PrivacyCenter\Providers;

use Capell\Core\Support\Migration\MigrationRootRegistry;
use Illuminate\Support\Facades\Config;
use Illuminate\Support\ServiceProvider;
use Override;

final class MigrationMetadataServiceProvider extends ServiceProvider
{
    #[Override]
    public function register(): void
    {
        $this->mergeConfigFrom(__DIR__ . '/../../config/capell-privacy-center.php', 'capell-privacy-center');

        $this->callAfterResolving(MigrationRootRegistry::class, static function (MigrationRootRegistry $registry): void {
            $registry->register('capell-app/privacy-center', __DIR__ . '/../../database/migrations', [
                '2026_05_31_000001_create_privacy_consent_policies_table' => Config::string('capell-privacy-center.tables.consent_policies', 'privacy_consent_policies'),
                '2026_05_31_000002_create_privacy_consent_records_table' => Config::string('capell-privacy-center.tables.consent_records', 'privacy_consent_records'),
                '2026_05_31_000003_create_privacy_policy_acceptances_table' => Config::string('capell-privacy-center.tables.policy_acceptances', 'privacy_policy_acceptances'),
                '2026_05_31_000004_create_privacy_retention_rules_table' => Config::string('capell-privacy-center.tables.retention_rules', 'privacy_retention_rules'),
                '2026_05_31_000005_create_privacy_requests_table' => Config::string('capell-privacy-center.tables.privacy_requests', 'privacy_requests'),
                '2026_10_21_000001_create_privacy_review_candidates_table' => self::baseTableName('capell-privacy-center.tables.review_candidates', 'privacy_review_candidates'),
                '2026_10_21_000002_create_privacy_review_deliveries_table' => self::baseTableName('capell-privacy-center.tables.review_deliveries', 'privacy_review_deliveries'),
            ]);
        });
    }

    private static function baseTableName(string $key, string $fallback): string
    {
        $name = config($key);

        return is_string($name) && $name !== '' ? $name : $fallback;
    }
}

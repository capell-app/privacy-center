<?php

declare(strict_types=1);

namespace Capell\PrivacyCenter\Health;

use Capell\Core\Contracts\Extensions\ChecksExtensionHealth;
use Capell\Core\Data\Diagnostics\DoctorCheckResultData;
use Capell\Core\Support\TableName;
use Capell\PrivacyCenter\Models\ConsentPolicy;
use Capell\PrivacyCenter\Models\ConsentRecord;
use Capell\PrivacyCenter\Models\PolicyAcceptance;
use Capell\PrivacyCenter\Models\PrivacyRequest;
use Capell\PrivacyCenter\Models\PrivacyReviewCandidate;
use Capell\PrivacyCenter\Models\PrivacyReviewDelivery;
use Capell\PrivacyCenter\Models\RetentionRule;
use Capell\PrivacyCenter\Providers\PrivacyCenterServiceProvider;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\Relation;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Schema;
use Override;

final class PrivacyCenterHealthCheck implements ChecksExtensionHealth
{
    /**
     * @var array<string, class-string<Model>>
     */
    private const array MODELS_BY_MORPH_ALIAS = [
        'privacy_consent_policy' => ConsentPolicy::class,
        'privacy_consent_record' => ConsentRecord::class,
        'privacy_policy_acceptance' => PolicyAcceptance::class,
        'privacy_request' => PrivacyRequest::class,
        'privacy_review_candidate' => PrivacyReviewCandidate::class,
        'privacy_review_delivery' => PrivacyReviewDelivery::class,
        'privacy_retention_rule' => RetentionRule::class,
    ];

    #[Override]
    public static function compatibleCapellApiVersion(): string
    {
        return '^1.0';
    }

    /**
     * @return Collection<int, DoctorCheckResultData>
     */
    public static function runDiagnostics(): Collection
    {
        $check = new self;

        return collect([
            $check->storageTablesCheck(),
            $check->modelMorphAliasCheck(),
            $check->serviceProviderCheck(),
            $check->identityHashSecretCheck(),
        ]);
    }

    public static function passed(): bool
    {
        return self::runDiagnostics()
            ->every(static fn (DoctorCheckResultData $result): bool => $result->passed);
    }

    /**
     * Asserts every privacy ledger storage table exists.
     */
    public function storageTablesCheck(): DoctorCheckResultData
    {
        $missingTables = $this->missingTables();

        return new DoctorCheckResultData(
            label: (string) __('capell-privacy-center::privacy.health.storage_tables.label'),
            passed: $missingTables === [],
            message: $missingTables === []
                ? (string) __('capell-privacy-center::privacy.health.storage_tables.passed')
                : (string) __('capell-privacy-center::privacy.health.storage_tables.failed', ['tables' => implode(', ', $missingTables)]),
            remediation: $missingTables === []
                ? null
                : (string) __('capell-privacy-center::privacy.health.storage_tables.remediation'),
            id: 'legacy.privacy.center.storage.tables',
        );
    }

    /**
     * Asserts the privacy models are discoverable through the morph map.
     */
    public function modelMorphAliasCheck(): DoctorCheckResultData
    {
        $unregisteredAliases = $this->unregisteredMorphAliases();

        return new DoctorCheckResultData(
            label: (string) __('capell-privacy-center::privacy.health.morph_aliases.label'),
            passed: $unregisteredAliases === [],
            message: $unregisteredAliases === []
                ? (string) __('capell-privacy-center::privacy.health.morph_aliases.passed')
                : (string) __('capell-privacy-center::privacy.health.morph_aliases.failed', ['aliases' => implode(', ', $unregisteredAliases)]),
            remediation: $unregisteredAliases === []
                ? null
                : (string) __('capell-privacy-center::privacy.health.morph_aliases.remediation'),
            id: 'legacy.privacy.center.model.morph.aliases',
        );
    }

    /**
     * Asserts a secret is available for non-reversible identity hashes.
     */
    public function identityHashSecretCheck(): DoctorCheckResultData
    {
        $hasSecret = $this->hasIdentityHashSecret();

        return new DoctorCheckResultData(
            label: (string) __('capell-privacy-center::privacy.health.hash_secret.label'),
            passed: $hasSecret,
            message: $hasSecret
                ? (string) __('capell-privacy-center::privacy.health.hash_secret.passed')
                : (string) __('capell-privacy-center::privacy.health.hash_secret.failed'),
            remediation: $hasSecret
                ? null
                : (string) __('capell-privacy-center::privacy.health.hash_secret.remediation'),
            id: 'legacy.privacy.center.identity.hash.secret',
        );
    }

    /**
     * Asserts Laravel has discovered and loaded the package service provider.
     */
    public function serviceProviderCheck(): DoctorCheckResultData
    {
        $providerLoaded = $this->isServiceProviderLoaded();

        return new DoctorCheckResultData(
            label: (string) __('capell-privacy-center::privacy.health.service_provider.label'),
            passed: $providerLoaded,
            message: $providerLoaded
                ? (string) __('capell-privacy-center::privacy.health.service_provider.passed')
                : (string) __('capell-privacy-center::privacy.health.service_provider.failed'),
            remediation: $providerLoaded
                ? null
                : (string) __('capell-privacy-center::privacy.health.service_provider.remediation'),
            id: 'legacy.privacy.center.service.provider',
        );
    }

    /**
     * @return list<string>
     */
    public function missingTables(): array
    {
        return array_values(collect($this->requiredTableNames())
            ->reject(static fn (string $tableName): bool => Schema::hasTable($tableName))
            ->values()
            ->all());
    }

    /**
     * @return list<string>
     */
    public function unregisteredMorphAliases(): array
    {
        return array_values(collect(self::MODELS_BY_MORPH_ALIAS)
            ->reject(static fn (string $modelClass, string $morphAlias): bool => Relation::getMorphedModel($morphAlias) === $modelClass)
            ->keys()
            ->values()
            ->all());
    }

    public function hasIdentityHashSecret(): bool
    {
        $secret = config('capell-privacy-center.hash_secret') ?: config('app.key');

        return is_string($secret) && $secret !== '';
    }

    public function isServiceProviderLoaded(): bool
    {
        return app()->getLoadedProviders()[PrivacyCenterServiceProvider::class] ?? false;
    }

    /**
     * @return list<string>
     */
    private function requiredTableNames(): array
    {
        return [
            $this->tableName('consent_policies', 'privacy_consent_policies'),
            $this->tableName('consent_records', 'privacy_consent_records'),
            $this->tableName('policy_acceptances', 'privacy_policy_acceptances'),
            $this->tableName('retention_rules', 'privacy_retention_rules'),
            $this->tableName('privacy_requests', 'privacy_requests'),
            $this->tableName('review_candidates', 'privacy_review_candidates'),
            $this->tableName('review_deliveries', 'privacy_review_deliveries'),
        ];
    }

    private function tableName(string $key, string $fallback): string
    {
        $tables = config('capell-privacy-center.tables', []);
        $value = is_array($tables) ? ($tables[$key] ?? null) : null;

        return TableName::resolve(is_string($value) && $value !== '' ? $value : $fallback);
    }
}

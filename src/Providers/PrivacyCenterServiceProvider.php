<?php

declare(strict_types=1);

namespace Capell\PrivacyCenter\Providers;

use Capell\Core\Facades\CapellCore;
use Capell\Core\Support\Packages\AbstractPackageServiceProvider;
use Capell\PrivacyCenter\Console\Commands\ApplyRetentionRulesCommand;
use Capell\PrivacyCenter\Console\Commands\SeedPrivacyCenterScreenshotFixtureCommand;
use Capell\PrivacyCenter\Models\ConsentPolicy;
use Capell\PrivacyCenter\Models\ConsentRecord;
use Capell\PrivacyCenter\Models\PolicyAcceptance;
use Capell\PrivacyCenter\Models\PrivacyRequest;
use Capell\PrivacyCenter\Models\RetentionRule;
use Capell\PrivacyCenter\Support\PrivacySubjectEraserRegistry;
use Capell\PrivacyCenter\Support\PrivacySubjectExporterRegistry;
use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Database\Eloquent\Relations\Relation;
use Illuminate\Http\Request;
use Illuminate\Routing\Router;
use Illuminate\Support\Facades\RateLimiter;
use Override;
use ReflectionProperty;
use Spatie\LaravelPackageTools\Package;

final class PrivacyCenterServiceProvider extends AbstractPackageServiceProvider
{
    public static string $name = 'capell-privacy-center';

    public static string $packageName = 'capell-app/privacy-center';

    #[Override]
    public function configurePackage(Package $package): void
    {
        $package
            ->name(self::$name)
            ->hasConfigFile(self::$name)
            ->hasTranslations()
            ->hasViews()
            ->hasMigrations([
                '2026_05_31_000001_create_privacy_consent_policies_table',
                '2026_05_31_000002_create_privacy_consent_records_table',
                '2026_05_31_000003_create_privacy_policy_acceptances_table',
                '2026_05_31_000004_create_privacy_retention_rules_table',
                '2026_05_31_000005_create_privacy_requests_table',
                '2026_10_04_000001_remove_implicit_timestamp_updates_from_privacy_center_privacy_consent_records',
                '2026_10_04_000002_remove_implicit_timestamp_updates_from_privacy_center_privacy_policy_acceptances',
                '2026_10_04_000003_remove_implicit_timestamp_updates_from_privacy_center_privacy_requests',
            ])
            ->hasCommands([
                ApplyRetentionRulesCommand::class,
                SeedPrivacyCenterScreenshotFixtureCommand::class,
            ]);
    }

    #[Override]
    public function packageRegistered(): void
    {
        $this->app->singleton(PrivacySubjectEraserRegistry::class);
        $this->app->singleton(PrivacySubjectExporterRegistry::class);
    }

    #[Override]
    protected function bootPackage(): self
    {
        $this->registerRateLimiters();

        return $this;
    }

    #[Override]
    protected function bootInstalledRuntime(): void
    {
        $this
            ->registerRoutes()
            ->registerModels()
            ->registerProtectedTables();

        Relation::morphMap([
            'privacy_consent_policy' => ConsentPolicy::class,
            'privacy_consent_record' => ConsentRecord::class,
            'privacy_policy_acceptance' => PolicyAcceptance::class,
            'privacy_request' => PrivacyRequest::class,
            'privacy_retention_rule' => RetentionRule::class,
        ], merge: true);

        $this->callAfterResolving(Schedule::class, function (Schedule $schedule): void {
            $schedule->command('privacy:apply-retention')
                ->daily()
                ->withoutOverlapping()
                ->onOneServer();
        });
    }

    #[Override]
    protected function isPackageInstalled(): bool
    {
        return CapellCore::isPackageInstalled(self::$packageName);
    }

    private function registerRateLimiters(): self
    {
        RateLimiter::for('capell-privacy-center-consent', fn (Request $request): Limit => Limit::perMinute(30)->by((string) $request->ip()));

        return $this;
    }

    private function registerRoutes(): self
    {
        $router = $this->app->make(Router::class);
        $groups = new ReflectionProperty(Router::class, 'groupStack');
        $previous = $groups->getValue($router);
        $groups->setValue($router, []);
        try {
            $this->loadRoutesFrom(__DIR__ . '/../../routes/web.php');
        } finally {
            $groups->setValue($router, $previous);
        }

        return $this;
    }

    private function registerModels(): self
    {
        $this->surface()->models([
            ConsentPolicy::class,
            ConsentRecord::class,
            PolicyAcceptance::class,
            PrivacyRequest::class,
            RetentionRule::class,
        ]);

        return $this;
    }

    private function registerProtectedTables(): self
    {
        $tables = config('capell-privacy-center.tables', []);

        if (! is_array($tables)) {
            return $this;
        }

        foreach ($tables as $tableName) {
            if (! is_string($tableName)) {
                continue;
            }

            if ($tableName === '') {
                continue;
            }

            CapellCore::registerProtectedTable(static fn (): string => $tableName);
        }

        return $this;
    }
}

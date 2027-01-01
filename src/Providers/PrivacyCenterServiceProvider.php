<?php

declare(strict_types=1);

namespace Capell\PrivacyCenter\Providers;

use Capell\Core\Contracts\Privacy\ConsentDecisionLookup;
use Capell\Core\Contracts\Privacy\ConsentDecisionProvider;
use Capell\Core\Contracts\Privacy\PrivacyReviewLedger;
use Capell\Core\Contracts\Privacy\PrivacyReviewResolutions;
use Capell\Core\Facades\CapellCore;
use Capell\Core\Support\Packages\AbstractPackageServiceProvider;
use Capell\Core\Support\Packages\RouteGroupIsolation;
use Capell\Frontend\Contracts\FrontendOutputCacheInvalidator;
use Capell\PrivacyCenter\Actions\RecordRetainedRecordsErasedAction;
use Capell\PrivacyCenter\Actions\RegisterPrivacyCenterFrontendRenderHooksAction;
use Capell\PrivacyCenter\Bridges\HtmlCacheBridge;
use Capell\PrivacyCenter\Console\Commands\ApplyRetentionRulesCommand;
use Capell\PrivacyCenter\Console\Commands\ListPrivacyReviewCandidatesCommand;
use Capell\PrivacyCenter\Console\Commands\NotifyOverduePrivacyRequestsCommand;
use Capell\PrivacyCenter\Console\Commands\PurgePrivacyExportDeliveriesCommand;
use Capell\PrivacyCenter\Console\Commands\ResolvePrivacyReviewCandidateCommand;
use Capell\PrivacyCenter\Console\Commands\ScanConsentScriptsCommand;
use Capell\PrivacyCenter\Console\Commands\SeedPrivacyCenterScreenshotFixtureCommand;
use Capell\PrivacyCenter\Enums\PolicyType;
use Capell\PrivacyCenter\Models\ConsentPolicy;
use Capell\PrivacyCenter\Models\ConsentRecord;
use Capell\PrivacyCenter\Models\PolicyAcceptance;
use Capell\PrivacyCenter\Models\PrivacyExportDelivery;
use Capell\PrivacyCenter\Models\PrivacyRequest;
use Capell\PrivacyCenter\Models\PrivacyReviewCandidate;
use Capell\PrivacyCenter\Models\PrivacyReviewDelivery;
use Capell\PrivacyCenter\Models\RetentionRule;
use Capell\PrivacyCenter\Support\ConsentCookie;
use Capell\PrivacyCenter\Support\ConsentSignalCookies;
use Capell\PrivacyCenter\Support\PrivacyCenterConsentDecisionLookup;
use Capell\PrivacyCenter\Support\PrivacyCenterConsentDecisionProvider;
use Capell\PrivacyCenter\Support\PrivacyCenterReviewLedger;
use Capell\PrivacyCenter\Support\PrivacyCenterReviewResolutions;
use Capell\PrivacyCenter\Support\PrivacyIdentifier;
use Capell\PrivacyCenter\Support\PrivacySubjectEraserRegistry;
use Capell\PrivacyCenter\Support\PrivacySubjectExporterRegistry;
use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Cookie\Middleware\EncryptCookies;
use Illuminate\Database\Eloquent\Relations\Relation;
use Illuminate\Http\Request;
use Illuminate\Routing\Router;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\RateLimiter;
use Override;
use Spatie\LaravelPackageTools\Package;

final class PrivacyCenterServiceProvider extends AbstractPackageServiceProvider
{
    /**
     * Core review contracts Privacy Center implements. Core binds defaults that record nothing; these replace them.
     *
     * @var array<class-string, class-string>
     */
    public const array REVIEW_CONTRACTS = [
        PrivacyReviewResolutions::class => PrivacyCenterReviewResolutions::class,
        PrivacyReviewLedger::class => PrivacyCenterReviewLedger::class,
    ];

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
                '2026_10_21_000001_create_privacy_review_candidates_table',
                '2026_10_21_000002_create_privacy_review_deliveries_table',
                '2026_11_01_000001_add_verification_audit_to_privacy_requests_table',
                '2026_11_04_000001_add_consent_id_to_privacy_consent_records_table',
                '2026_11_04_000002_create_privacy_export_deliveries_table',
                '2026_11_11_000001_rename_unprefixed_privacy_export_deliveries_table',
                '2026_11_12_000001_add_overdue_notified_at_to_privacy_requests_table',
                '2026_11_12_000002_add_requester_email_to_privacy_requests_table',
                '2026_12_26_000001_add_corrected_from_to_privacy_review_candidates_table',
                '2026_12_30_000010_index_the_columns_privacy_center_looks_up',
            ])
            ->hasCommands([
                ApplyRetentionRulesCommand::class,
                ListPrivacyReviewCandidatesCommand::class,
                NotifyOverduePrivacyRequestsCommand::class,
                PurgePrivacyExportDeliveriesCommand::class,
                ResolvePrivacyReviewCandidateCommand::class,
                ScanConsentScriptsCommand::class,
                SeedPrivacyCenterScreenshotFixtureCommand::class,
            ]);
    }

    #[Override]
    public function packageRegistered(): void
    {
        $this->app->singleton(PrivacySubjectEraserRegistry::class);
        $this->app->singleton(PrivacySubjectExporterRegistry::class);
        foreach (self::REVIEW_CONTRACTS as $contract => $implementation) {
            $this->app->bind($contract, $implementation);
        }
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
            ->registerProtectedTables()
            ->registerConsentRuntime();

        // A package that kept records under hold announces when it finally erases them (see the action).
        Event::listen(RecordRetainedRecordsErasedAction::EVENT, static function (string $contributor, string $reason, array $erasedIds): void {
            RecordRetainedRecordsErasedAction::run($contributor, $reason, array_values(array_filter($erasedIds, is_int(...))));
        });

        Relation::morphMap([
            'privacy_consent_policy' => ConsentPolicy::class,
            'privacy_consent_record' => ConsentRecord::class,
            'privacy_policy_acceptance' => PolicyAcceptance::class,
            'privacy_request' => PrivacyRequest::class,
            'privacy_review_candidate' => PrivacyReviewCandidate::class,
            'privacy_review_delivery' => PrivacyReviewDelivery::class,
            'privacy_export_delivery' => PrivacyExportDelivery::class,
            'privacy_retention_rule' => RetentionRule::class,
        ], merge: true);

        $this->callAfterResolving(Schedule::class, function (Schedule $schedule): void {
            $schedule->command('privacy:apply-retention')
                ->daily()
                ->withoutOverlapping()
                ->onOneServer();
            $schedule->command('privacy:notify-overdue')
                ->daily()
                ->withoutOverlapping()
                ->onOneServer();
            $schedule->command('privacy:purge-export-deliveries')
                ->hourly()
                ->withoutOverlapping()
                ->onOneServer();
        });
    }

    private function registerConsentRuntime(): self
    {
        // The runtime reads the visitor's choice on cached pages, so the cookie stays plain JSON.
        EncryptCookies::except([ConsentCookie::NAME, ...ConsentSignalCookies::names()]);

        // Core's server-side consent decisions (such as its page-view counter's visitor marker)
        // follow the visitor's Privacy Centre choice instead of the site defaults.
        $this->app->bind(ConsentDecisionProvider::class, PrivacyCenterConsentDecisionProvider::class);
        // Queued work asks the stored records, not a cookie, for a consent subject's current decision.
        $this->app->bind(ConsentDecisionLookup::class, PrivacyCenterConsentDecisionLookup::class);

        RegisterPrivacyCenterFrontendRenderHooksAction::run($this->app, self::$packageName);

        // Cached pages carry the cookie policy version; a new version must reach them so
        // visitors are asked again.
        $invalidate = static function (ConsentPolicy $policy): void {
            // A policy that stops being the cookie policy changes the version as well.
            if ($policy->type !== PolicyType::Cookie && ($policy->getPrevious()['type'] ?? null) !== PolicyType::Cookie->value) {
                return;
            }

            // After the commit: a page drawn before it would be stored with the old version and stay.
            DB::afterCommit(static function (): void {
                if (app()->bound(FrontendOutputCacheInvalidator::class)) {
                    resolve(FrontendOutputCacheInvalidator::class)->invalidateAll();
                }

                HtmlCacheBridge::clearEveryPage();
            });
        };
        ConsentPolicy::saved($invalidate);
        ConsentPolicy::deleted($invalidate);

        return $this;
    }

    private function registerRateLimiters(): self
    {
        // One visitor's consent ID gets a few saves a minute; the address limit stops a client
        // that rotates consent IDs from filling the evidence table.
        RateLimiter::for('capell-privacy-center-consent', static fn (Request $request): array => [
            Limit::perMinute(10)->by('consent:' . (ConsentCookie::decode($request->cookie(ConsentCookie::NAME))->consentId ?? 'ip:' . $request->ip())),
            Limit::perMinute(60)->by('consent-ip:' . $request->ip()),
        ]);

        RateLimiter::for('capell-privacy-center-runtime-script', static fn (Request $request): Limit => Limit::perMinute(120)->by('privacy-runtime:' . $request->ip()));

        // A leaked link cannot be hammered: each address gets a handful of attempts.
        RateLimiter::for('capell-privacy-center-export-download', static fn (Request $request): Limit => Limit::perMinute(10)->by('privacy-export:' . $request->ip()));

        // Requests are capped per address and per email, so the form cannot be used to flood a
        // mailbox or the operator queue. The answer is the same whether or not the email is known.
        RateLimiter::for('capell-privacy-center-request-intake', static function (Request $request): array {
            $email = $request->input('email');

            return [
                Limit::perMinute(5)->by('privacy-intake-ip:' . $request->ip()),
                Limit::perHour(20)->by('privacy-intake-ip-hourly:' . $request->ip()),
                Limit::perHour(3)->by('privacy-intake-email:' . (is_string($email) ? (PrivacyIdentifier::hashNullable($email) ?? 'none') : 'none')),
            ];
        });

        RateLimiter::for('capell-privacy-center-request-verify', static fn (Request $request): Limit => Limit::perMinute(10)->by('privacy-intake-verify:' . $request->ip()));

        return $this;
    }

    private function registerRoutes(): self
    {
        RouteGroupIsolation::run($this->app->make(Router::class), function (): void {
            $this->loadRoutesFrom(__DIR__ . '/../../routes/web.php');
        });

        return $this;
    }

    private function registerModels(): self
    {
        $this->surface()->models([
            ConsentPolicy::class,
            ConsentRecord::class,
            PolicyAcceptance::class,
            PrivacyRequest::class,
            PrivacyReviewCandidate::class,
            PrivacyReviewDelivery::class,
            PrivacyExportDelivery::class,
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

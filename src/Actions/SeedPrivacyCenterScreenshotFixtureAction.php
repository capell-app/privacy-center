<?php

declare(strict_types=1);

namespace Capell\PrivacyCenter\Actions;

use Capell\PrivacyCenter\Enums\PrivacyRequestStatus;
use Capell\PrivacyCenter\Enums\PrivacyRequestType;
use Capell\PrivacyCenter\Enums\RetentionAction;
use Capell\PrivacyCenter\Models\ConsentRecord;
use Capell\PrivacyCenter\Models\PolicyAcceptance;
use Capell\PrivacyCenter\Models\PrivacyRequest;
use Capell\PrivacyCenter\Models\RetentionRule;
use Capell\ScreenshotFixtures\FixtureState;
use RuntimeException;

final class SeedPrivacyCenterScreenshotFixtureAction
{
    private const string Reference = 'CAPELL-SCREENSHOT-PRIVACY-001';

    public static function run(): PrivacyRequest
    {
        self::assertDisposableScreenshotEnvironment();

        require_once (str_contains(__DIR__, '/vendor/capell-app/') ? dirname(__DIR__, 5) : dirname(__DIR__, 4)) . '/scripts/screenshots/FixtureState.php';
        FixtureState::boot();

        /** @var PrivacyRequest $request */
        $request = (new PrivacyRequest)->getConnection()->transaction(static function (): PrivacyRequest {
            $seedDate = now()->toImmutable();
            foreach ([
                ['workshop_enquiries', PrivacyRequest::class, 90, RetentionAction::Delete, 'Consent to respond to workshop enquiries'],
                ['visitor_analytics', ConsentRecord::class, 365, RetentionAction::Anonymize, 'Legitimate interests in improving studio services'],
                ['document_acceptances', PolicyAcceptance::class, 2555, RetentionAction::Review, 'Legal obligation to retain policy acceptance evidence'],
            ] as [$domain, $recordType, $days, $action, $basis]) {
                RetentionRule::query()->updateOrCreate(
                    ['site_id' => null, 'data_domain' => $domain, 'metadata->screenshot_fixture' => 'record-state'],
                    ['record_type' => $recordType, 'retention_days' => $days, 'action' => $action, 'legal_basis' => $basis, 'is_active' => true, 'metadata' => ['screenshot_fixture' => 'record-state']],
                );
            }

            return PrivacyRequest::query()->updateOrCreate(
                ['reference' => self::Reference],
                [
                    'site_id' => null,
                    'requester_type' => null,
                    'requester_id' => null,
                    'subject_type' => null,
                    'subject_id' => null,
                    'type' => PrivacyRequestType::Access,
                    'status' => PrivacyRequestStatus::Submitted,
                    'email_hash' => hash('sha256', 'screenshot-subject@example.test'),
                    'submitted_at' => $seedDate->subHour(),
                    'due_at' => $seedDate->addDays(28),
                    'verified_at' => null,
                    'fulfilled_at' => null,
                    'rejected_at' => null,
                    'rejection_reason' => null,
                    'workflow_payload' => ['requested_scope' => 'account and consent records'],
                    'metadata' => ['capell.screenshot_fixture' => 'record-state'],
                ],
            );
        });

        return $request;
    }

    private static function assertDisposableScreenshotEnvironment(): void
    {
        $configuredAppPath = getenv('CAPELL_SCREENSHOT_APP_PATH');
        $basePath = realpath(base_path());
        $appPath = is_string($configuredAppPath) ? realpath($configuredAppPath) : false;

        throw_unless(
            self::isLocalOrTestingEnvironment()
                && in_array(getenv('CAPELL_SCREENSHOT_FIXTURE'), ['1', 'true', 'record-state'], true)
                && is_string($basePath)
                && is_string($appPath)
                && $basePath === $appPath
                && ($basePath === realpath((str_contains(__DIR__, '/vendor/capell-app/') ? dirname(__DIR__, 5) : dirname(__DIR__, 4)) . '/vendor/orchestra/testbench-core/laravel')
                    || str_starts_with($basePath, (str_contains(__DIR__, '/vendor/capell-app/') ? dirname(__DIR__, 5) : dirname(__DIR__, 4)) . '/tmp/testbench-skeletons/')),
            RuntimeException::class,
            'Privacy Centre screenshot fixtures require the explicit disposable local screenshot environment.',
        );
    }

    private static function isLocalOrTestingEnvironment(): bool
    {
        $environment = app()->bound('config') ? config('app.env') : getenv('APP_ENV');

        return in_array($environment, ['local', 'testing'], true);
    }
}

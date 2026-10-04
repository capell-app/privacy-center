<?php

declare(strict_types=1);

use Capell\PrivacyCenter\Actions\ApplyRetentionRuleAction;
use Capell\PrivacyCenter\Actions\SeedPrivacyCenterScreenshotFixtureAction;
use Capell\PrivacyCenter\Enums\PrivacyRequestStatus;
use Capell\PrivacyCenter\Models\PrivacyRequest;
use Capell\PrivacyCenter\Models\RetentionRule;
use Capell\PrivacyCenter\Tests\PrivacyCenterTestCase;

uses(PrivacyCenterTestCase::class);

function withPrivacyCenterScreenshotFixtureEnvironment(Closure $callback): void
{
    // Capture the prior values so the finally block RESTORES them. A bare
    // putenv('APP_ENV') unsets the variable rather than putting back what was
    // there, which leaks missing global state into every later test in the
    // same process and makes this file exit non-zero under failOnRisky.
    $names = ['CAPELL_SCREENSHOT_FIXTURE', 'CAPELL_SCREENSHOT_APP_PATH', 'APP_ENV'];

    $previous = [];

    foreach ($names as $name) {
        $previous[$name] = getenv($name);
    }

    putenv('CAPELL_SCREENSHOT_FIXTURE=record-state');
    putenv('CAPELL_SCREENSHOT_APP_PATH=' . base_path());
    putenv('APP_ENV=testing');

    try {
        $callback();
    } finally {
        foreach ($names as $name) {
            $value = $previous[$name];

            putenv($value === false ? $name : $name . '=' . $value);
        }
    }
}

it('seeds one submitted privacy request with workflow actions available', function (): void {
    withPrivacyCenterScreenshotFixtureEnvironment(function (): void {
        $first = SeedPrivacyCenterScreenshotFixtureAction::run();
        $second = SeedPrivacyCenterScreenshotFixtureAction::run();

        expect($second->getKey())->toBe($first->getKey())
            ->and(PrivacyRequest::query()->count())->toBe(1)
            ->and($second->status)->toBe(PrivacyRequestStatus::Submitted)
            ->and(RetentionRule::query()->where('is_active', true)->count())->toBe(3)
            ->and(RetentionRule::query()->pluck('retention_days')->all())->toBe([90, 365, 2555])
            ->and($second->metadata)->toMatchArray(['capell.screenshot_fixture' => 'record-state']);
    });
});

it('dry-runs every seeded retention rule successfully', function (): void {
    withPrivacyCenterScreenshotFixtureEnvironment(function (): void {
        SeedPrivacyCenterScreenshotFixtureAction::run();
        $rules = RetentionRule::query()->where('metadata->screenshot_fixture', 'record-state')->get();

        expect($rules)->toHaveCount(3);
        foreach ($rules as $rule) {
            $result = ApplyRetentionRuleAction::run($rule, dryRun: true);

            expect($result->ruleId)->toBe($rule->id)
                ->and($result->recordType)->toBe($rule->record_type)
                ->and($result->action)->toBe($rule->action)
                ->and($result->matchedRecords)->toBe(0)
                ->and($result->affectedRecords)->toBe(0);
        }
    });
});

it('refuses to seed outside the explicit disposable screenshot environment', function (): void {
    expect(fn (): PrivacyRequest => SeedPrivacyCenterScreenshotFixtureAction::run())
        ->toThrow(RuntimeException::class, 'explicit disposable local screenshot environment');
});

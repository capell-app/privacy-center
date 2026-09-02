<?php

declare(strict_types=1);

use Capell\PrivacyCenter\Actions\SeedPrivacyCenterScreenshotFixtureAction;
use Capell\PrivacyCenter\Enums\PrivacyRequestStatus;
use Capell\PrivacyCenter\Models\PrivacyRequest;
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
            ->and($second->metadata)->toMatchArray(['capell.screenshot_fixture' => 'record-state']);
    });
});

it('refuses to seed outside the explicit disposable screenshot environment', function (): void {
    expect(fn (): PrivacyRequest => SeedPrivacyCenterScreenshotFixtureAction::run())
        ->toThrow(RuntimeException::class, 'explicit disposable local screenshot environment');
});

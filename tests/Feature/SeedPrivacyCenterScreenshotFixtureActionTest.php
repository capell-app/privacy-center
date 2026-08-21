<?php

declare(strict_types=1);

use Capell\PrivacyCenter\Actions\SeedPrivacyCenterScreenshotFixtureAction;
use Capell\PrivacyCenter\Enums\PrivacyRequestStatus;
use Capell\PrivacyCenter\Models\PrivacyRequest;
use Capell\PrivacyCenter\Tests\PrivacyCenterTestCase;
use RuntimeException;

uses(PrivacyCenterTestCase::class);

function withPrivacyCenterScreenshotFixtureEnvironment(Closure $callback): void
{
    putenv('CAPELL_SCREENSHOT_FIXTURE=record-state');
    putenv('CAPELL_SCREENSHOT_APP_PATH=' . base_path());
    putenv('APP_ENV=testing');

    try {
        $callback();
    } finally {
        putenv('CAPELL_SCREENSHOT_FIXTURE');
        putenv('CAPELL_SCREENSHOT_APP_PATH');
        putenv('APP_ENV');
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

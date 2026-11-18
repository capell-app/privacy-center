<?php

declare(strict_types=1);

use Capell\PrivacyCenter\Actions\ScanConsentScriptsAction;
use Capell\PrivacyCenter\Data\ConsentScriptFindingData;
use Capell\PrivacyCenter\Tests\PrivacyCenterTestCase;

uses(PrivacyCenterTestCase::class);

beforeEach(function (): void {
    config()->set('app.url', 'https://app.example.test');
    config()->set('capell-privacy-center.consent.purposes', ['youtube' => 'marketing']);
});

function fixtureTemplates(): string
{
    return __DIR__ . '/../Fixtures/templates';
}

/** @return array<string, ConsentScriptFindingData> */
function findingsByHost(): array
{
    $byHost = [];

    foreach (ScanConsentScriptsAction::run([fixtureTemplates()])->findings as $finding) {
        $byHost[$finding->host ?? 'dynamic'] = $finding;
    }

    return $byHost;
}

it('lists only third-party scripts and frames, in file order', function (): void {
    $inventory = ScanConsentScriptsAction::run([fixtureTemplates()]);

    expect($inventory->filesScanned)->toBe(1)
        ->and(array_map(static fn (ConsentScriptFindingData $f): string => $f->host ?? 'dynamic', $inventory->findings))
        ->toBe(['analytics.example.net', 'stats.example.org', 'odd.example.com', 'cdn.example.io', 'www.youtube.com', 'maps.example.com', 'dynamic'])
        ->and($inventory->findings[0]->line)->toBe(4);
});

it('treats a consent placeholder with a known category or purpose as waiting for consent', function (): void {
    $byHost = findingsByHost();

    expect($byHost['stats.example.org']->deferred)->toBeTrue()
        ->and($byHost['stats.example.org']->consent)->toBe('analytics')
        ->and($byHost['stats.example.org']->needsAttention())->toBeFalse()
        ->and($byHost['www.youtube.com']->deferred)->toBeTrue()
        ->and($byHost['www.youtube.com']->needsAttention())->toBeFalse();
});

it('flags scripts and frames that load before consent', function (): void {
    $byHost = findingsByHost();

    expect($byHost['analytics.example.net']->needsAttention())->toBeTrue()
        ->and($byHost['analytics.example.net']->consent)->toBeNull()
        // A data-capell-consent attribute alone does not stop a script from loading.
        ->and($byHost['cdn.example.io']->deferred)->toBeFalse()
        ->and($byHost['cdn.example.io']->needsAttention())->toBeTrue()
        ->and($byHost['maps.example.com']->needsAttention())->toBeTrue()
        ->and($byHost['dynamic']->needsAttention())->toBeTrue();
});

it('flags a category the consent runtime does not know', function (): void {
    expect(findingsByHost()['odd.example.com']->knownConsent)->toBeFalse()
        ->and(findingsByHost()['odd.example.com']->needsAttention())->toBeTrue();
});

it('exits with failure while anything needs attention and success once it is gated', function (): void {
    $this->runPrivacyReviewCommand('privacy:scan-consent-scripts', ['--path' => [fixtureTemplates()]])
        ->expectsOutputToContain('Loads before consent')
        ->assertFailed();

    $clean = sys_get_temp_dir() . '/capell-consent-scan-' . bin2hex(random_bytes(4));
    mkdir($clean);
    file_put_contents($clean . '/ok.blade.php', '<script type="text/plain" data-capell-consent="analytics" data-src="https://stats.example.org/a.js"></script>');

    try {
        $this->runPrivacyReviewCommand('privacy:scan-consent-scripts', ['--path' => [$clean], '--json' => true])->assertSuccessful();
    } finally {
        exec('rm -rf ' . escapeshellarg($clean));
    }
});

it('reads nothing from a path that does not exist', function (): void {
    expect(ScanConsentScriptsAction::run([fixtureTemplates() . '/missing'])->findings)->toBe([]);
});

it('scans the configured paths when none are given', function (): void {
    config()->set('capell-privacy-center.scanner.paths', [fixtureTemplates()]);

    expect(ScanConsentScriptsAction::run()->findings)->toHaveCount(7);
});

it('treats the application helpers and Vite as first party', function (): void {
    $inventory = ScanConsentScriptsAction::run([__DIR__ . '/../Fixtures/templates-first-party']);

    expect($inventory->filesScanned)->toBe(1)->and($inventory->findings)->toBe([]);

    $this->runPrivacyReviewCommand('privacy:scan-consent-scripts', ['--path' => [__DIR__ . '/../Fixtures/templates-first-party']])->assertSuccessful();
});

it('reports an inline loader that pulls in a third-party script before consent', function (): void {
    $inventory = ScanConsentScriptsAction::run([__DIR__ . '/../Fixtures/templates-inline']);

    expect($inventory->findings)->toHaveCount(2)
        ->and($inventory->findings[0]->inline)->toBeTrue()
        ->and($inventory->findings[0]->host)->toBe('www.googletagmanager.com')
        ->and($inventory->findings[0]->deferred)->toBeFalse()
        ->and($inventory->findings[0]->needsAttention())->toBeTrue()
        // The same loader inside a consent placeholder waits for the visitor.
        ->and($inventory->findings[1]->host)->toBe('stats.example.org')
        ->and($inventory->findings[1]->deferred)->toBeTrue()
        ->and($inventory->findings[1]->needsAttention())->toBeFalse();

    $this->runPrivacyReviewCommand('privacy:scan-consent-scripts', ['--path' => [__DIR__ . '/../Fixtures/templates-inline']])->assertFailed();
});

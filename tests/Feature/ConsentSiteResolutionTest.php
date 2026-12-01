<?php

declare(strict_types=1);

use Capell\Core\Contracts\Privacy\ConsentDecisionProvider;
use Capell\Core\Enums\ConsentDecision;
use Capell\Core\Models\Language;
use Capell\Core\Models\Site;
use Capell\Core\Models\SiteDomain;
use Capell\Frontend\Contracts\RenderedModelTracker;
use Capell\Frontend\Support\ModelServing\NullRenderedModelTracker;
use Capell\PrivacyCenter\Actions\RegisterConsentPolicyAction;
use Capell\PrivacyCenter\Actions\ResolveConsentSaveSiteAction;
use Capell\PrivacyCenter\Actions\ResolveConsentSiteIdAction;
use Capell\PrivacyCenter\Data\ConsentPolicyData;
use Capell\PrivacyCenter\Enums\PolicyType;
use Capell\PrivacyCenter\Support\ConsentCookie;
use Capell\PrivacyCenter\Tests\PrivacyCenterTestCase;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Exceptions;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

uses(PrivacyCenterTestCase::class);

// Package routes, such as the Insights beacon, are shared by every site on a host, so their own
// URL does not say which site the visitor is on.

function consentSiteBeaconRequest(?string $version = null): Request
{
    $cookies = $version === null ? [] : [ConsentCookie::NAME => json_encode(['id' => (string) Str::uuid(), 'v' => $version, 'c' => ['analytics']], JSON_THROW_ON_ERROR)];

    return Request::create('https://insights.example/capell/insights/events', 'POST', cookies: $cookies);
}

/**
 * A site served at the address, built with the package's own site helper because this test
 * database has no media table for the factories' themes.
 */
function consentSiteOn(PrivacyCenterTestCase $test, ?string $path = null): Site
{
    // This test application loads no Frontend provider, so it lacks the activity log settings the
    // site domain observer reads and the model tracker the site loader asks for on a cached read.
    config(['activitylog.enabled' => false, 'activitylog.default_auth_driver' => null]);
    app()->scopedIf(RenderedModelTracker::class, fn (): RenderedModelTracker => new NullRenderedModelTracker);
    $site = Site::query()->findOrFail((fn (): int => $this->createPrivacyCenterSite())->call($test));
    SiteDomain::factory()->site($site)->language(Language::query()->findOrFail($site->language_id))
        ->createOne(['domain' => 'insights.example', 'scheme' => 'https', 'path' => $path]);

    return $site;
}

function registerConsentSiteCookiePolicy(int $siteId, string $version): void
{
    RegisterConsentPolicyAction::run(new ConsentPolicyData(
        key: 'cookies',
        version: $version,
        title: 'Cookie policy',
        type: PolicyType::Cookie,
        siteId: $siteId,
        publishedAt: now()->subMinute(),
    ));
}

it('decides against the cookie policy of the site the route already placed the request on', function (): void {
    $root = consentSiteOn($this);
    $mounted = consentSiteOn($this, 'fr');
    registerConsentSiteCookiePolicy($root->id, 'root-1');
    registerConsentSiteCookiePolicy($mounted->id, 'fr-2');

    // The visitor accepted the /fr site's policy; the beacon's own URL is on the root site.
    $request = consentSiteBeaconRequest('fr-2');
    $request->attributes->set('site', $mounted);

    expect(ResolveConsentSiteIdAction::run($request))->toBe($mounted->id)
        ->and(resolve(ConsentDecisionProvider::class)->decide('analytics', $request))->toBe(ConsentDecision::Granted);
});

it("goes on without a site, and reports it, when the request host's site cannot be loaded", function (): void {
    Exceptions::fake();
    // A site with no translation for its domain's language cannot be loaded by Core's resolver.
    consentSiteOn($this)->translations()->delete();

    $request = consentSiteBeaconRequest('v1');

    expect(ResolveConsentSiteIdAction::run($request))->toBeNull()
        // The decision asks for the site's policy version again, and must not fail either.
        ->and(fn (): ConsentDecision => resolve(ConsentDecisionProvider::class)->decide('analytics', $request))->not->toThrow(Throwable::class);

    Exceptions::assertReported(fn (Exception $exception): bool => str_contains($exception->getMessage(), 'No translation found for site'));
});

it('reports a site that cannot be loaded when it works out which sites a consent save may name', function (): void {
    Exceptions::fake();
    // A site with no translation for its domain's language cannot be loaded by Core's resolver.
    consentSiteOn($this)->translations()->delete();

    expect(fn (): ?int => ResolveConsentSaveSiteAction::run(Request::create('https://insights.example/privacy/consent', 'POST')))
        ->toThrow(ValidationException::class);

    Exceptions::assertReported(fn (Exception $exception): bool => str_contains($exception->getMessage(), 'No translation found for site'));
});

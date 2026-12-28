<?php

declare(strict_types=1);

use Capell\Core\Contracts\Privacy\ConsentDecisionProvider;
use Capell\Core\Data\Rendering\RenderHookContext;
use Capell\Frontend\Actions\Performance\RecordExtensionRenderContributionAction;
use Capell\Frontend\Actions\Performance\RecordManifestRenderContributionAction;
use Capell\Frontend\Data\Performance\ExtensionRenderContributionData;
use Capell\PrivacyCenter\Actions\RegisterConsentPolicyAction;
use Capell\PrivacyCenter\Actions\ResolveConsentSiteIdAction;
use Capell\PrivacyCenter\Data\ConsentPolicyData;
use Capell\PrivacyCenter\Enums\PolicyType;
use Capell\PrivacyCenter\Http\Middleware\PrimeConsentPolicyVersion;
use Capell\PrivacyCenter\Support\ConsentCookie;
use Capell\PrivacyCenter\Support\RenderHooks\ConsentBannerRenderHook;
use Capell\PrivacyCenter\Support\RenderHooks\ConsentRuntimeRenderHook;
use Capell\PrivacyCenter\Tests\PrivacyCenterTestCase;
use Carbon\CarbonInterface;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Symfony\Component\HttpFoundation\Response;

uses(PrivacyCenterTestCase::class);

/** Draws what Privacy Center puts on every public page, for one visitor, and records it as the frontend does. */
function drawConsentPartsFor(?string $cookie): string
{
    $request = Request::create('/');

    if ($cookie !== null) {
        $request->cookies->set(ConsentCookie::NAME, $cookie);
    }

    app()->instance('request', $request);
    resolve(PrimeConsentPolicyVersion::class)->handle($request, static fn (): Response => new Response);

    $html = '';

    foreach ([new ConsentRuntimeRenderHook, new ConsentBannerRenderHook] as $hook) {
        $output = $hook->render(new RenderHookContext(location: 'bodyEnd', item: null));
        RecordManifestRenderContributionAction::run('capell-app/privacy-center', 'render-hook', $hook::class, 1.0, renderedOutput: $output);
        $html .= $output;
    }

    return $html;
}

function consentKeepsPageOutOfTheCache(): bool
{
    return array_any(
        resolve(RecordExtensionRenderContributionAction::class)->recorded(),
        static fn (ExtensionRenderContributionData $part): bool => ! $part->cacheable || $part->sensitiveOutput,
    );
}

function cookiePolicyWithDates(?int $siteId, string $version, CarbonInterface $published, ?CarbonInterface $effective = null, ?CarbonInterface $retired = null): void
{
    RegisterConsentPolicyAction::run(new ConsentPolicyData(
        key: 'cookies-' . $version,
        version: $version,
        title: 'Cookie policy',
        type: PolicyType::Cookie,
        siteId: $siteId,
        effectiveAt: $effective,
        publishedAt: $published,
        retiredAt: $retired,
    ));
}

beforeEach(function (): void {
    $this->siteId = $this->createPrivacyCenterSite();
    ResolveConsentSiteIdAction::shouldRun()->andReturn($this->siteId);
    cookiePolicyWithDates($this->siteId, 'v1', now()->subDay());
});

// Bug caught: the manifest called all of Privacy Center's output private, so its banner, which is on every page, kept
// every page of the site out of the page cache.
it('lets a page with the consent banner be stored, and draws the same parts for every visitor', function (): void {
    $undecided = drawConsentPartsFor(null);

    expect(consentKeepsPageOutOfTheCache())->toBeFalse();

    $consentId = (string) Str::uuid();
    $accepted = drawConsentPartsFor(json_encode(['id' => $consentId, 'v' => 'v1', 'c' => ['analytics', 'marketing']], JSON_THROW_ON_ERROR));

    expect(consentKeepsPageOutOfTheCache())->toBeFalse()
        ->and($accepted)->toBe($undecided)
        ->and($accepted)->toContain('capell-privacy-consent-config', 'data-privacy-consent-banner')
        ->and($accepted)->not->toContain($consentId);
});

it('keeps a page private when something on it asks for the visitor\'s consent', function (?string $categories): void {
    drawConsentPartsFor($categories === null ? null : json_encode(['id' => (string) Str::uuid(), 'v' => 'v1', 'c' => [$categories]], JSON_THROW_ON_ERROR));
    resolve(ConsentDecisionProvider::class)->decide('marketing', request());

    expect(consentKeepsPageOutOfTheCache())->toBeTrue();
})->with(['no choice yet' => null, 'accepted' => 'marketing', 'refused' => 'analytics']);

it('lets a page be stored when it only asks about essential cookies, which nobody can refuse', function (): void {
    drawConsentPartsFor(null);
    resolve(ConsentDecisionProvider::class)->decide('essential', request());

    expect(consentKeepsPageOutOfTheCache())->toBeFalse();
});

it('keeps pages private while the cookie policy has a change set for later', function (string $date, bool $ownSite): void {
    $later = now()->addWeek();
    cookiePolicyWithDates(
        $ownSite ? $this->siteId : null,
        'v2',
        $date === 'published' ? $later : now()->subHour(),
        $date === 'effective' ? $later : null,
        $date === 'retired' ? $later : null,
    );

    drawConsentPartsFor(null);
    expect(consentKeepsPageOutOfTheCache())->toBeTrue();

    $this->travelTo($later->addMinute());
    drawConsentPartsFor(null);
    expect(consentKeepsPageOutOfTheCache())->toBeFalse();
})->with(['published', 'effective', 'retired'])->with(['own policy' => true, 'global policy' => false]);

it('does not mind a change set for another site or for a policy that has ended', function (): void {
    cookiePolicyWithDates($this->createPrivacyCenterSite(), 'other', now()->addWeek());
    cookiePolicyWithDates($this->siteId, 'ended', now()->subMonth(), retired: now()->subWeek());

    drawConsentPartsFor(null);

    expect(consentKeepsPageOutOfTheCache())->toBeFalse();
});

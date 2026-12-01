<?php

declare(strict_types=1);

use Capell\Core\Contracts\Privacy\ConsentDecisionLookup;
use Capell\Core\Enums\ConsentDecision;
use Capell\Core\Events\ConsentDecisionsChanged;
use Capell\PrivacyCenter\Actions\RegisterConsentPolicyAction;
use Capell\PrivacyCenter\Data\ConsentPolicyData;
use Capell\PrivacyCenter\Enums\ConsentDecision as RecordedDecision;
use Capell\PrivacyCenter\Enums\CookieCategory;
use Capell\PrivacyCenter\Enums\PolicyType;
use Capell\PrivacyCenter\Models\ConsentRecord;
use Capell\PrivacyCenter\Support\ConsentCookie;
use Capell\PrivacyCenter\Support\ConsentSiteReference;
use Capell\PrivacyCenter\Tests\PrivacyCenterTestCase;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Exceptions;
use Symfony\Component\HttpFoundation\Cookie;

uses(PrivacyCenterTestCase::class);

/**
 * Saves the visitor's choice through the public route and returns their consent cookie's value.
 *
 * @param  list<string>  $categories
 */
function privacyCenterSaveConsent(PrivacyCenterTestCase $test, array $categories, ?string $cookie = null): string
{
    $request = $cookie === null ? $test : $test->withUnencryptedCookie(ConsentCookie::NAME, $cookie);
    $saved = $request->post(route('capell-privacy-center.consent.store'), ['categories' => $categories]);
    $value = $saved->getCookie(ConsentCookie::NAME, false);
    expect($value)->toBeInstanceOf(Cookie::class);

    return (string) $value?->getValue();
}

function privacyCenterSubject(string $cookie): string
{
    $state = ConsentCookie::decode($cookie);
    assert($state !== null);

    return $state->consentId;
}

it('answers a subject\'s current decision from the stored records, latest first', function (): void {
    // Bug caught: queued work trusted the decision it saw when it was queued, so a later withdrawal never stopped it.
    $cookie = privacyCenterSaveConsent($this, [CookieCategory::Analytics->value]);
    $subject = privacyCenterSubject($cookie);
    $lookup = resolve(ConsentDecisionLookup::class);
    expect($lookup->decisionFor($subject, 'analytics', null))->toBe(ConsentDecision::Granted)
        ->and($lookup->decisionFor($subject, 'marketing', null))->toBe(ConsentDecision::Denied)
        ->and($lookup->decisionFor('nobody', 'analytics', null))->toBe(ConsentDecision::Undecided);

    privacyCenterSaveConsent($this, [], $cookie);
    expect($lookup->decisionFor($subject, 'analytics', null))->toBe(ConsentDecision::Denied);

    ConsentRecord::query()->where('consent_id', $subject)->update(['revoked_at' => now()]);
    expect($lookup->decisionFor($subject, 'analytics', null))->toBe(ConsentDecision::Denied);
});

it('treats a grant made under a replaced cookie policy as undecided', function (): void {
    // Codex finding 7. Bug caught: a grant under an older policy kept a stored purchase sendable after the policy changed.
    RegisterConsentPolicyAction::run(new ConsentPolicyData(key: 'cookies', version: 'v1', title: 'Cookie policy', type: PolicyType::Cookie, siteId: null, publishedAt: now()->subHour()));
    $subject = privacyCenterSubject(privacyCenterSaveConsent($this, [CookieCategory::Analytics->value]));
    $lookup = resolve(ConsentDecisionLookup::class);
    expect($lookup->decisionFor($subject, 'analytics', null))->toBe(ConsentDecision::Granted);

    RegisterConsentPolicyAction::run(new ConsentPolicyData(key: 'cookies', version: 'v2', title: 'Cookie policy', type: PolicyType::Cookie, siteId: null, publishedAt: now()->subMinute()));

    expect($lookup->decisionFor($subject, 'analytics', null))->toBe(ConsentDecision::Undecided);
});

it('saves a withdrawal and sets its refusal cookies even when a listener of the announcement fails', function (): void {
    // Codex finding 2. Bug caught: the announcement ran inline and unguarded, so a failing integration turned a
    // committed refusal into a 500 and the browser never received its refusal cookie.
    $cookie = privacyCenterSaveConsent($this, [CookieCategory::Analytics->value]);
    $subject = privacyCenterSubject($cookie);
    Exceptions::fake();
    Event::listen(ConsentDecisionsChanged::class, static function (): never {
        throw new RuntimeException('integration storage is down');
    });

    $refused = $this->withUnencryptedCookie(ConsentCookie::NAME, $cookie)->post(route('capell-privacy-center.consent.store'), ['categories' => []]);

    $refused->assertRedirect();
    $state = ConsentCookie::decode((string) $refused->getCookie(ConsentCookie::NAME, false)?->getValue());
    expect($state?->consentId)->toBe($subject)->and($state?->grantedCategories)->toBe([])
        ->and(resolve(ConsentDecisionLookup::class)->decisionFor($subject, 'analytics', null))->toBe(ConsentDecision::Denied);
    Exceptions::assertReported(RuntimeException::class);
});

it('answers only for the site the decision was recorded on, under that site\'s current policy', function (): void {
    // Codex round 2, finding 1. Bug caught: the lookup ignored the site, so a grant on root site A under v1 authorised a
    // send for mounted site B after B moved to v2, because the consent cookie is shared by every site on the host.
    $siteA = (object) ['id' => (fn (): int => $this->createPrivacyCenterSite())->call($this)];
    $siteB = (object) ['id' => (fn (): int => $this->createPrivacyCenterSite())->call($this)];
    RegisterConsentPolicyAction::run(new ConsentPolicyData(key: 'cookies-a', version: 'v1', title: 'Cookie policy', type: PolicyType::Cookie, siteId: $siteA->id, publishedAt: now()->subHour()));
    RegisterConsentPolicyAction::run(new ConsentPolicyData(key: 'cookies-b', version: 'v2', title: 'Cookie policy', type: PolicyType::Cookie, siteId: $siteB->id, publishedAt: now()->subHour()));
    ConsentRecord::query()->create([
        'site_id' => $siteA->id, 'policy_version' => 'v1', 'consent_id' => 'shared-subject',
        'category' => CookieCategory::Analytics, 'decision' => RecordedDecision::Granted, 'decided_at' => now(),
    ]);
    $lookup = resolve(ConsentDecisionLookup::class);

    expect($lookup->decisionFor('shared-subject', 'analytics', $siteA->id))->toBe(ConsentDecision::Granted)
        ->and($lookup->decisionFor('shared-subject', 'analytics', $siteB->id))->toBe(ConsentDecision::Undecided);
});

it('ignores a site reference for a site that is not served on the request host', function (): void {
    // Bug caught: trusting any posted site would let a page on one host record consent for a site on another.
    $elsewhere = (fn (): int => $this->createPrivacyCenterSite())->call($this);

    $this->postJson(route('capell-privacy-center.consent.store'), [
        'categories' => [CookieCategory::Analytics->value], 'surface' => 'banner', 'site' => ConsentSiteReference::for($elsewhere),
    ])->assertOk();

    expect(ConsentRecord::query()->where('site_id', $elsewhere)->count())->toBe(0)
        ->and(ConsentRecord::query()->count())->toBeGreaterThan(0);
});

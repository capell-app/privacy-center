<?php

declare(strict_types=1);

use Capell\Core\Contracts\Privacy\ConsentDecisionProvider;
use Capell\Core\Enums\ConsentDecision as CoreConsentDecision;
use Capell\Core\Events\ConsentDecisionsChanged;
use Capell\PrivacyCenter\Data\ConsentPreferencesData;
use Capell\PrivacyCenter\Enums\ConsentDecision;
use Capell\PrivacyCenter\Enums\CookieCategory;
use Capell\PrivacyCenter\Models\ConsentRecord;
use Capell\PrivacyCenter\Support\ConsentCookie;
use Capell\PrivacyCenter\Support\PrivacyCenterConsentDecisionProvider;
use Capell\PrivacyCenter\Tests\PrivacyCenterTestCase;
use Illuminate\Contracts\Encryption\Encrypter;
use Illuminate\Cookie\Middleware\EncryptCookies;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Route;
use Symfony\Component\HttpFoundation\Cookie;

uses(PrivacyCenterTestCase::class);

it('renders a public cache-safe consent preference center without admin internals', function (): void {
    expect(Route::has('capell-privacy-center.consent.show'))->toBeTrue()
        ->and(Route::has('capell-privacy-center.consent.store'))->toBeTrue();

    $response = $this->get(route('capell-privacy-center.consent.show'));

    $response->assertOk()
        ->assertSee(__('capell-privacy-center::privacy.public.preferences.title'))
        ->assertSee(CookieCategory::Analytics->getLabel())
        ->assertDontSee('filament', false)
        ->assertDontSee('/admin', false)
        ->assertDontSee('privacy_consent_records')
        ->assertDontSee('subject_id')
        ->assertDontSee('policy_id');
});

it('throttles public consent preference writes', function (): void {
    $route = Route::getRoutes()->getByName('capell-privacy-center.consent.store');

    throw_if($route === null, RuntimeException::class, 'Expected privacy consent store route to be registered.');

    expect($route->gatherMiddleware())->toContain('throttle:capell-privacy-center-consent');
});

it('records public consent preferences through the consent ledger action', function (): void {
    $response = $this->post(route('capell-privacy-center.consent.store'), [
        'categories' => [
            CookieCategory::Analytics->value,
            CookieCategory::Preferences->value,
        ],
    ]);

    $response->assertRedirect(route('capell-privacy-center.consent.show'));

    expect(ConsentRecord::query()->count())->toBe(count(CookieCategory::cases()))
        ->and(ConsentRecord::query()
            ->where('category', CookieCategory::Essential)
            ->where('decision', ConsentDecision::Granted)
            ->exists())->toBeTrue()
        ->and(ConsentRecord::query()
            ->where('category', CookieCategory::Analytics)
            ->where('decision', ConsentDecision::Granted)
            ->exists())->toBeTrue()
        ->and(ConsentRecord::query()
            ->where('category', CookieCategory::Marketing)
            ->where('decision', ConsentDecision::Denied)
            ->exists())->toBeTrue();
});

it('builds consent records from a public preference payload', function (): void {
    $preferences = ConsentPreferencesData::from([
        'categories' => [
            CookieCategory::Analytics->value,
            CookieCategory::Preferences,
            'unknown',
            null,
        ],
    ]);

    $decisions = [];

    foreach ($preferences->consentRecords() as $consentRecord) {
        $decisions[$consentRecord->category->value] = $consentRecord->decision;
    }

    expect($preferences->grants(CookieCategory::Analytics))->toBeTrue()
        ->and($preferences->grants(CookieCategory::Marketing))->toBeFalse()
        ->and($preferences->consentRecords())->toHaveCount(count(CookieCategory::cases()))
        ->and($decisions[CookieCategory::Essential->value] ?? null)->toBe(ConsentDecision::Granted)
        ->and($decisions[CookieCategory::Analytics->value] ?? null)->toBe(ConsentDecision::Granted)
        ->and($decisions[CookieCategory::Preferences->value] ?? null)->toBe(ConsentDecision::Granted)
        ->and($decisions[CookieCategory::Marketing->value] ?? null)->toBe(ConsentDecision::Denied);
});

it('publishes a plain signal cookie for each granted category and withdraws the others', function (): void {
    $response = $this->post(route('capell-privacy-center.consent.store'), [
        'categories' => [CookieCategory::Analytics->value],
    ]);

    $cookies = collect($response->headers->getCookies())->keyBy(static fn (Cookie $cookie): string => $cookie->getName());
    $analytics = $cookies->get('capell_consent_analytics');
    $marketing = $cookies->get('capell_consent_marketing');

    expect($analytics)->toBeInstanceOf(Cookie::class)
        ->and($analytics?->getValue())->toBe('granted')
        ->and($analytics?->isHttpOnly())->toBeFalse()
        ->and($analytics?->getSameSite())->toBe(Cookie::SAMESITE_LAX)
        ->and($marketing)->toBeInstanceOf(Cookie::class)
        ->and($marketing?->isCleared())->toBeTrue()
        ->and($cookies->has('capell_consent_essential'))->toBeFalse();
});

it('keeps the signal cookies host-only when a session domain is configured, and also withdraws any domain-wide copy', function (): void {
    config()->set('session.domain', '.example.test');

    $response = $this->post(route('capell-privacy-center.consent.store'), [
        'categories' => [CookieCategory::Analytics->value],
    ]);

    $signals = collect($response->headers->getCookies())
        ->filter(static fn (Cookie $cookie): bool => str_starts_with($cookie->getName(), 'capell_consent_'));
    $hostOnly = $signals->filter(static fn (Cookie $cookie): bool => $cookie->getDomain() === null)->keyBy(static fn (Cookie $cookie): string => $cookie->getName());
    $domainWide = $signals->filter(static fn (Cookie $cookie): bool => $cookie->getDomain() !== null);

    expect($hostOnly->get('capell_consent_analytics')?->getValue())->toBe('granted')
        ->and($hostOnly->get('capell_consent_marketing')?->isCleared())->toBeTrue()
        ->and($domainWide->every(static fn (Cookie $cookie): bool => $cookie->isCleared() && $cookie->getDomain() === '.example.test'))->toBeTrue()
        ->and($domainWide->map(static fn (Cookie $cookie): string => $cookie->getName())->sort()->values()->all())
        ->toBe(['capell_consent_functional', 'capell_consent_marketing', 'capell_consent_preferences']);
});

it('keeps the consent cookie host-only when a session domain is configured, and expires any domain-wide copy', function (): void {
    config()->set('session.domain', '.example.test');

    $response = $this->post(route('capell-privacy-center.consent.store'), [
        'categories' => [CookieCategory::Analytics->value],
    ]);

    $consent = collect($response->headers->getCookies())
        ->filter(static fn (Cookie $cookie): bool => $cookie->getName() === 'capell_privacy_consent');
    $current = $consent->first(static fn (Cookie $cookie): bool => ! $cookie->isCleared());
    $domainWide = $consent->first(static fn (Cookie $cookie): bool => $cookie->getDomain() !== null);

    expect($current?->getDomain())->toBeNull()
        ->and($domainWide?->isCleared())->toBeTrue()
        ->and($domainWide?->getDomain())->toBe('.example.test');
});

it('lets the consent cookie live for 180 days by default', function (): void {
    expect(config('capell-privacy-center.consent.cookie_lifetime_days'))->toBe(180);

    $response = $this->post(route('capell-privacy-center.consent.store'), [
        'categories' => [CookieCategory::Analytics->value],
    ]);

    $consent = collect($response->headers->getCookies())
        ->first(static fn (Cookie $cookie): bool => $cookie->getName() === 'capell_privacy_consent' && ! $cookie->isCleared());

    expect($consent?->getExpiresTime())->toBeGreaterThan(time() + 179 * 86400)->toBeLessThan(time() + 181 * 86400);
});

it('withdraws the marketing signal under Global Privacy Control even when marketing was chosen', function (): void {
    $response = $this->withHeader('Sec-GPC', '1')->post(route('capell-privacy-center.consent.store'), [
        'categories' => [CookieCategory::Marketing->value],
    ]);

    $marketing = collect($response->headers->getCookies())->first(static fn (Cookie $cookie): bool => $cookie->getName() === 'capell_consent_marketing');

    expect($marketing?->isCleared())->toBeTrue();
});

it('leaves the signal cookies unencrypted so cached pages and other packages can read them', function (): void {
    $middleware = new EncryptCookies(app(Encrypter::class));

    expect($middleware->isDisabled('capell_consent_analytics'))->toBeTrue()
        ->and($middleware->isDisabled('capell_consent_marketing'))->toBeTrue();
});

it('announces a visitor withdrawing analytics under the same consent subject they granted it under', function (): void {
    // Bug caught: a withdrawal saved here never reached server-side work waiting on the visitor's earlier grant.
    $announced = [];
    Event::listen(ConsentDecisionsChanged::class, static function (ConsentDecisionsChanged $event) use (&$announced): void {
        $announced[] = $event;
    });
    $granted = $this->post(route('capell-privacy-center.consent.store'), ['categories' => [CookieCategory::Analytics->value]]);
    $cookie = $granted->getCookie(ConsentCookie::NAME, false);
    expect($cookie)->toBeInstanceOf(Cookie::class);
    $provider = resolve(ConsentDecisionProvider::class);
    assert($provider instanceof PrivacyCenterConsentDecisionProvider);
    $subject = $provider->consentSubject(Request::create('/', cookies: [ConsentCookie::NAME => $cookie?->getValue()]));
    assert(is_string($subject));

    $this->withUnencryptedCookie(ConsentCookie::NAME, (string) $cookie?->getValue())
        ->post(route('capell-privacy-center.consent.store'), ['categories' => []]);

    expect($announced)->toHaveCount(2)
        ->and($announced[0]->subject)->toBe($subject)->and($announced[0]->decisionFor('analytics'))->toBe(CoreConsentDecision::Granted)
        ->and($announced[1]->subject)->toBe($subject)->and($announced[1]->decisionFor('analytics'))->toBe(CoreConsentDecision::Denied)
        ->and($announced[1]->decisionFor('essential'))->toBe(CoreConsentDecision::Granted);
});

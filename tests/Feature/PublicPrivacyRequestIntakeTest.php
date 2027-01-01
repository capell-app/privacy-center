<?php

declare(strict_types=1);

use Capell\Admin\Contracts\Extenders\SiteSchemaExtender;
use Capell\PrivacyCenter\Actions\OpenPrivacyRequestAction;
use Capell\PrivacyCenter\Actions\ResolveConsentSiteIdAction;
use Capell\PrivacyCenter\Actions\SubmitPublicPrivacyRequestAction;
use Capell\PrivacyCenter\Actions\VerifyPublicPrivacyRequestAction;
use Capell\PrivacyCenter\Data\PrivacyRequestData;
use Capell\PrivacyCenter\Data\PublicPrivacyRequestData;
use Capell\PrivacyCenter\Enums\PrivacyRequestStatus;
use Capell\PrivacyCenter\Enums\PrivacyRequestType;
use Capell\PrivacyCenter\Enums\PrivacyVerificationMethod;
use Capell\PrivacyCenter\Filament\Extenders\PrivacyCenterSiteSchemaExtender;
use Capell\PrivacyCenter\Models\PrivacyRequest;
use Capell\PrivacyCenter\Notifications\PrivacyRequestVerificationNotification;
use Capell\PrivacyCenter\Support\PrivacyIdentifier;
use Capell\PrivacyCenter\Support\PrivacyOverdueRecipients;
use Capell\PrivacyCenter\Support\PrivacyRequestIntake;
use Capell\PrivacyCenter\Tests\PrivacyCenterTestCase;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\Toggle;
use Filament\Schemas\Schema;
use Illuminate\Notifications\AnonymousNotifiable;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\URL;
use Illuminate\Support\Str;

uses(PrivacyCenterTestCase::class);

function enableIntakeSite(PrivacyCenterTestCase $test, bool $siteFlag = true): int
{
    $siteId = (fn (): int => $this->createPrivacyCenterSite())->call($test);
    DB::table('sites')->where('id', $siteId)->update(['meta' => json_encode([PrivacyRequestIntake::SITE_META_KEY => $siteFlag])]);

    return $siteId;
}

function onSite(int $siteId): void
{
    ResolveConsentSiteIdAction::clearFake();
    ResolveConsentSiteIdAction::shouldRun()->andReturn($siteId);
}

/** Submits the public form and returns the emailed confirmation link. */
function submitAndCaptureLink(PrivacyCenterTestCase $test, string $email = 'person@example.com', string $type = 'access'): string
{
    $test->post(route('capell-privacy-center.requests.store'), ['type' => $type, 'email' => $email])
        ->assertRedirect(route('capell-privacy-center.requests.show'));

    $url = null;
    Notification::assertSentOnDemand(
        PrivacyRequestVerificationNotification::class,
        function (PrivacyRequestVerificationNotification $notification, array $channels, AnonymousNotifiable $notifiable) use ($email, &$url): bool {
            $url = $notification->url;

            return $notifiable->routes['mail'] === $email;
        },
    );

    return (string) $url;
}

beforeEach(function (): void {
    config()->set('capell-privacy-center.request_intake.enabled', true);
    Notification::fake();
});

it('takes a request, emails a confirmation link and queues it as verified only once confirmed', function (): void {
    onSite(enableIntakeSite($this));

    $this->get(route('capell-privacy-center.requests.show'))
        ->assertOk()
        ->assertHeader('Cache-Control', 'no-store, private')
        ->assertSee(__('capell-privacy-center::privacy.public.request_intake.title'))
        ->assertSee(__('capell-privacy-center::privacy.public.request_intake.types.delete'));

    $link = submitAndCaptureLink($this);
    $request = PrivacyRequest::query()->sole();

    expect($request->status)->toBe(PrivacyRequestStatus::Verifying)
        ->and($request->verified_at)->toBeNull()
        ->and($request->email_hash)->toBe(PrivacyIdentifier::hashNullable('person@example.com'))
        ->and($request->reference)->toStartWith('PR-')
        ->and($link)->toContain($request->reference)
        ->and(json_encode($request->metadata))->not->toContain(Str::afterLast(parse_url($link, PHP_URL_PATH) ?: '', '/'));

    // Opening the link only asks for confirmation, so a link scanner cannot confirm it.
    $this->get($link)->assertOk()->assertSee(__('capell-privacy-center::privacy.public.request_intake.verify.confirm'));
    expect($request->refresh()->status)->toBe(PrivacyRequestStatus::Verifying);

    $this->post($link)->assertOk()->assertSee($request->reference);

    $request->refresh();
    expect($request->status)->toBe(PrivacyRequestStatus::Processing)
        ->and($request->verified_at)->not->toBeNull()
        ->and($request->verification_method)->toBe(PrivacyVerificationMethod::EmailConfirmation)
        ->and($request->verification_evidence)->toContain('emailed link')
        ->and(data_get($request->metadata, 'public_intake.verification_token_hash'))->toBeNull();
});

it('refuses a link that was already used', function (): void {
    onSite(enableIntakeSite($this));
    $link = submitAndCaptureLink($this);

    $this->post($link)->assertOk();
    $this->post($link)->assertStatus(410)->assertSee(__('capell-privacy-center::privacy.public.request_intake.verify.unavailable'));
    $this->get($link)->assertStatus(410);
});

it('refuses an expired link and keeps the request out of the queue', function (): void {
    onSite(enableIntakeSite($this));
    $link = submitAndCaptureLink($this);

    $this->travel(PrivacyRequestIntake::verificationHours() + 1)->hours();

    $this->post($link)->assertStatus(410);
    expect(PrivacyRequest::query()->sole()->status)->toBe(PrivacyRequestStatus::Verifying);
});

it('refuses a link whose token or signature was altered', function (): void {
    onSite(enableIntakeSite($this));
    $link = submitAndCaptureLink($this);

    $this->post(str_replace('signature=', 'signature=0', $link))->assertForbidden();

    $request = PrivacyRequest::query()->sole();
    $forged = URL::signedRoute('capell-privacy-center.requests.verify', ['reference' => $request->reference, 'token' => str_repeat('a', 64)]);
    $this->post($forged)->assertStatus(410);
    expect($request->refresh()->status)->toBe(PrivacyRequestStatus::Verifying);
});

it('replaces the earlier link when the same open request is sent again', function (): void {
    onSite(enableIntakeSite($this));
    $first = submitAndCaptureLink($this);
    Notification::fake();
    $second = submitAndCaptureLink($this);

    expect(PrivacyRequest::query()->count())->toBe(1)->and($second)->not->toBe($first);
    $this->post($first)->assertStatus(410);
    $this->post($second)->assertOk();
});

it('does not open or email a duplicate of a confirmed open request', function (): void {
    onSite(enableIntakeSite($this));
    $this->post(submitAndCaptureLink($this))->assertOk();
    Notification::fake();

    $this->post(route('capell-privacy-center.requests.store'), ['type' => 'access', 'email' => 'PERSON@example.com '])
        ->assertRedirect(route('capell-privacy-center.requests.show'));

    expect(PrivacyRequest::query()->count())->toBe(1);
    Notification::assertNothingSent();
});

it('gives the same answer whether or not an address already has a request', function (): void {
    $siteId = enableIntakeSite($this);
    onSite($siteId);
    OpenPrivacyRequestAction::run(new PrivacyRequestData(type: PrivacyRequestType::Delete, siteId: $siteId, email: 'known@example.com'));

    $known = $this->followingRedirects()->post(route('capell-privacy-center.requests.store'), ['type' => 'delete', 'email' => 'known@example.com']);
    $unknown = $this->followingRedirects()->post(route('capell-privacy-center.requests.store'), ['type' => 'delete', 'email' => 'unknown@example.com']);

    $strip = static fn (string $html): string => (string) preg_replace('/name="_token" value="[^"]*"/', '', $html);

    expect($known->status())->toBe($unknown->status())
        ->and($strip((string) $known->getContent()))->toBe($strip((string) $unknown->getContent()));
});

it('silently drops a submission that fills the hidden field', function (): void {
    onSite(enableIntakeSite($this));

    $this->post(route('capell-privacy-center.requests.store'), ['type' => 'access', 'email' => 'bot@example.com', 'website' => 'https://spam.test'])
        ->assertRedirect(route('capell-privacy-center.requests.show'))
        ->assertSessionHas('capell_privacy_center_request_submitted', true);

    expect(PrivacyRequest::query()->count())->toBe(0);
    Notification::assertNothingSent();
});

it('rejects an invalid email or a type the form does not offer', function (): void {
    onSite(enableIntakeSite($this));

    $this->post(route('capell-privacy-center.requests.store'), ['type' => 'access', 'email' => 'not-an-email'])->assertSessionHasErrors('email');
    $this->post(route('capell-privacy-center.requests.store'), ['type' => 'restrict', 'email' => 'person@example.com'])->assertSessionHasErrors('type');

    expect(PrivacyRequest::query()->count())->toBe(0);
});

it('limits repeated submissions for the same email', function (): void {
    onSite(enableIntakeSite($this));

    foreach (range(1, 3) as $attempt) {
        $this->withServerVariables(['REMOTE_ADDR' => '10.0.0.' . $attempt])
            ->post(route('capell-privacy-center.requests.store'), ['type' => 'access', 'email' => 'flood@example.com'])
            ->assertRedirect();
    }

    $this->withServerVariables(['REMOTE_ADDR' => '10.0.0.9'])
        ->post(route('capell-privacy-center.requests.store'), ['type' => 'access', 'email' => 'Flood@Example.com'])
        ->assertTooManyRequests();
});

it('limits repeated submissions from one address', function (): void {
    onSite(enableIntakeSite($this));

    foreach (range(1, 5) as $attempt) {
        $this->post(route('capell-privacy-center.requests.store'), ['type' => 'access', 'email' => 'person' . $attempt . '@example.com'])->assertRedirect();
    }

    $this->post(route('capell-privacy-center.requests.store'), ['type' => 'access', 'email' => 'another@example.com'])->assertTooManyRequests();
});

it('only confirms a request on the site it was made on', function (): void {
    $siteA = enableIntakeSite($this);
    $siteB = enableIntakeSite($this);
    onSite($siteA);
    $link = submitAndCaptureLink($this);

    onSite($siteB);
    $this->get($link)->assertStatus(410);
    $this->post($link)->assertStatus(410);
    expect(PrivacyRequest::query()->sole())
        ->site_id->toBe($siteA)
        ->status->toBe(PrivacyRequestStatus::Verifying);
});

it('answers not found while the installation or the site has the form turned off', function (): void {
    onSite(enableIntakeSite($this, siteFlag: false));
    $this->get(route('capell-privacy-center.requests.show'))->assertNotFound();
    $this->post(route('capell-privacy-center.requests.store'), ['type' => 'access', 'email' => 'person@example.com'])->assertNotFound();

    onSite(enableIntakeSite($this));
    config()->set('capell-privacy-center.request_intake.enabled', false);
    $this->get(route('capell-privacy-center.requests.show'))->assertNotFound();

    ResolveConsentSiteIdAction::clearFake();
    ResolveConsentSiteIdAction::shouldRun()->andReturn(null);
    config()->set('capell-privacy-center.request_intake.enabled', true);
    $this->get(route('capell-privacy-center.requests.show'))->assertNotFound();

    expect(PrivacyRequest::query()->count())->toBe(0);
});

it('keeps internal identifiers and authoring surfaces out of the public pages and email', function (): void {
    onSite(enableIntakeSite($this));
    $form = (string) $this->get(route('capell-privacy-center.requests.show'))->getContent();
    $link = submitAndCaptureLink($this);
    $request = PrivacyRequest::query()->sole();
    $confirm = (string) $this->get($link)->getContent();
    $done = (string) $this->post($link)->getContent();

    $mail = null;
    Notification::assertSentOnDemand(PrivacyRequestVerificationNotification::class, function (PrivacyRequestVerificationNotification $notification) use (&$mail): bool {
        $mail = $notification->toMail(new AnonymousNotifiable);

        return true;
    });

    foreach ([$form, $confirm, $done] as $html) {
        expect($html)->not->toContain('filament')
            ->not->toContain('/admin')
            ->not->toContain('email_hash')
            ->not->toContain((string) $request->email_hash)
            ->not->toContain('privacy_requests')
            ->not->toContain('site_id');
    }

    throw_unless($mail instanceof MailMessage, RuntimeException::class, 'Expected the confirmation email.');

    expect($done)->toContain($request->reference)
        ->and(implode(' ', $mail->introLines))->toContain($request->reference)
        ->and($mail->actionUrl)->toBe($link)
        ->and($mail->actionUrl)->not->toContain('/' . $request->id . '/');
});

it('lets site editors turn the form on from the site details', function (): void {
    $components = (new PrivacyCenterSiteSchemaExtender)->extendSiteMetaDetailsComponents(Schema::make(), []);

    $toggle = $components[0] ?? null;
    throw_unless($toggle instanceof Toggle, RuntimeException::class, 'Expected the intake toggle.');

    $contacts = $components[1] ?? null;
    throw_unless($contacts instanceof Textarea, RuntimeException::class, 'Expected the overdue alert contacts field.');

    expect($components)->toHaveCount(2)
        ->and($toggle->getName())->toBe(PrivacyRequestIntake::SITE_META_KEY)
        ->and($contacts->getName())->toBe(PrivacyOverdueRecipients::SITE_META_KEY)
        ->and(collect(app()->tagged(SiteSchemaExtender::TAG))->contains(static fn (object $extender): bool => $extender instanceof PrivacyCenterSiteSchemaExtender))->toBeTrue();
});

it('ignores unknown request types in configuration and defaults the link lifetime', function (): void {
    config()->set('capell-privacy-center.request_intake.types', ['access', 'nonsense', 'access', 5]);
    config()->set('capell-privacy-center.request_intake.verification_expires_after_hours', 0);

    expect(PrivacyRequestIntake::types())->toBe([PrivacyRequestType::Access])
        ->and(PrivacyRequestIntake::verificationHours())->toBe(24)
        ->and(PrivacyRequestIntake::enabledFor(null))->toBeFalse()
        ->and(VerifyPublicPrivacyRequestAction::usableRequest('PR-NONE', 'x', 1, lock: false))->toBeNull();

    SubmitPublicPrivacyRequestAction::run(new PublicPrivacyRequestData(PrivacyRequestType::Access, 'a@example.com', enableIntakeSite($this)));
    $request = PrivacyRequest::query()->sole();
    $request->forceFill(['metadata' => ['public_intake' => ['verification_token_hash' => PrivacyRequestIntake::tokenHash('t'), 'verification_expires_at' => 'not a date']]])->save();

    expect(VerifyPublicPrivacyRequestAction::usableRequest($request->reference, 't', (int) $request->site_id, lock: false))->toBeNull();
});

it('mails a working link at an address of this installation', function (): void {
    config()->set('app.url', 'https://tidewater.test');
    onSite(enableIntakeSite($this));

    $this->post('https://elsewhere.example' . route('capell-privacy-center.requests.store', absolute: false), ['type' => 'access', 'email' => 'person@example.com'])
        ->assertRedirect();

    $url = '';
    Notification::assertSentOnDemand(
        PrivacyRequestVerificationNotification::class,
        function (PrivacyRequestVerificationNotification $notification) use (&$url): bool {
            $url = $notification->url;

            return true;
        },
    );

    expect($url)->toStartWith('https://tidewater.test/');
    $this->get($url)->assertOk();
});

<?php

declare(strict_types=1);

use Capell\PrivacyCenter\Actions\NotifyOverduePrivacyRequestsAction;
use Capell\PrivacyCenter\Enums\PrivacyRequestStatus;
use Capell\PrivacyCenter\Enums\PrivacyRequestType;
use Capell\PrivacyCenter\Models\PrivacyRequest;
use Capell\PrivacyCenter\Notifications\PrivacyRequestsOverdueNotification;
use Capell\PrivacyCenter\Support\PrivacyOverdueRecipients;
use Capell\PrivacyCenter\Tests\PrivacyCenterTestCase;
use Carbon\CarbonImmutable;
use Illuminate\Console\Scheduling\Event;
use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Contracts\Notifications\Dispatcher;
use Illuminate\Notifications\AnonymousNotifiable;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Notification;

uses(PrivacyCenterTestCase::class);

function openRequest(string $reference, ?CarbonImmutable $dueAt, PrivacyRequestStatus $status = PrivacyRequestStatus::Processing): PrivacyRequest
{
    return PrivacyRequest::query()->create([
        'reference' => $reference,
        'type' => PrivacyRequestType::Access,
        'status' => $status,
        'submitted_at' => CarbonImmutable::parse('2026-01-01 09:00:00'),
        'due_at' => $dueAt,
    ]);
}

beforeEach(function (): void {
    Notification::fake();
    config()->set('capell-privacy-center.overdue_alerts', [
        'enabled' => true,
        'recipients' => ['dpo@example.com', 'privacy@example.com'],
    ]);
    $this->travelTo(CarbonImmutable::parse('2026-03-01 08:00:00'));
});

it('alerts the recipients once about open requests past their deadline', function (): void {
    $late = openRequest('PR-LATE', CarbonImmutable::parse('2026-02-20 00:00:00'));
    $submitted = openRequest('PR-SUBMITTED', CarbonImmutable::parse('2026-02-25 00:00:00'), PrivacyRequestStatus::Submitted);
    openRequest('PR-DUE-TOMORROW', CarbonImmutable::parse('2026-03-02 00:00:00'));
    openRequest('PR-NO-DEADLINE', null);
    openRequest('PR-FULFILLED', CarbonImmutable::parse('2026-02-01 00:00:00'), PrivacyRequestStatus::Fulfilled);
    openRequest('PR-REJECTED', CarbonImmutable::parse('2026-02-01 00:00:00'), PrivacyRequestStatus::Rejected);
    openRequest('PR-CANCELLED', CarbonImmutable::parse('2026-02-01 00:00:00'), PrivacyRequestStatus::Cancelled);

    $result = NotifyOverduePrivacyRequestsAction::run();

    expect($result->requests)->toBe(2)->and($result->recipients)->toBe(2);
    Notification::assertSentOnDemandTimes(PrivacyRequestsOverdueNotification::class, 2);
    Notification::assertSentOnDemand(
        PrivacyRequestsOverdueNotification::class,
        function (PrivacyRequestsOverdueNotification $notification): bool {
            expect(array_column($notification->requests, 'reference'))->toBe(['PR-LATE', 'PR-SUBMITTED']);

            return true;
        },
    );
    expect($late->refresh()->overdue_notified_at?->toIso8601String())->toBe(CarbonImmutable::now()->toIso8601String())
        ->and($submitted->refresh()->overdue_notified_at)->not->toBeNull()
        ->and(PrivacyRequest::query()->whereNotNull('overdue_notified_at')->count())->toBe(2);
});

it('does not repeat itself on later runs but announces newly overdue requests', function (): void {
    openRequest('PR-FIRST', CarbonImmutable::parse('2026-02-20 00:00:00'));
    NotifyOverduePrivacyRequestsAction::run();

    $this->travelTo(CarbonImmutable::parse('2026-03-02 08:00:00'));
    expect(NotifyOverduePrivacyRequestsAction::run()->requests)->toBe(0);
    Notification::assertSentOnDemandTimes(PrivacyRequestsOverdueNotification::class, 2);

    openRequest('PR-SECOND', CarbonImmutable::parse('2026-03-03 00:00:00'));
    $this->travelTo(CarbonImmutable::parse('2026-03-04 08:00:00'));

    expect(NotifyOverduePrivacyRequestsAction::run()->requests)->toBe(1);
    Notification::assertSentOnDemandTimes(PrivacyRequestsOverdueNotification::class, 4);
});

it('judges the deadline at the moment the alert runs', function (): void {
    openRequest('PR-EDGE', CarbonImmutable::parse('2026-03-01 08:00:00'));

    expect(NotifyOverduePrivacyRequestsAction::run()->requests)->toBe(0);

    $this->travelTo(CarbonImmutable::parse('2026-03-01 08:00:01'));

    expect(NotifyOverduePrivacyRequestsAction::run()->requests)->toBe(1);
});

it('holds the alert until a recipient is configured instead of marking requests as announced', function (): void {
    $log = Log::spy();
    config()->set('capell-privacy-center.overdue_alerts.recipients', ['not-an-address', '']);
    $request = openRequest('PR-LATE', CarbonImmutable::parse('2026-02-20 00:00:00'));

    $result = NotifyOverduePrivacyRequestsAction::run();

    expect($result->requests)->toBe(0)->and($result->unannounced)->toBe(1)
        ->and($request->refresh()->overdue_notified_at)->toBeNull();
    Notification::assertNothingSent();
    $log->shouldHaveReceived('warning')->once();

    $this->runPrivacyReviewCommand('privacy:notify-overdue')->expectsOutputToContain('CAPELL_PRIVACY_CENTER_OVERDUE_ALERT_RECIPIENTS')->assertSuccessful();

    config()->set('capell-privacy-center.overdue_alerts.recipients', 'dpo@example.com, dpo@example.com');

    expect(NotifyOverduePrivacyRequestsAction::run()->recipients)->toBe(1);
});

it('sends nothing when alerts are switched off', function (): void {
    config()->set('capell-privacy-center.overdue_alerts.enabled', false);
    openRequest('PR-LATE', CarbonImmutable::parse('2026-02-20 00:00:00'));

    expect(NotifyOverduePrivacyRequestsAction::run()->requests)->toBe(0);
    Notification::assertNothingSent();
});

it('keeps requester details out of the alert email', function (): void {
    $request = openRequest('PR-LATE', CarbonImmutable::parse('2026-02-20 00:00:00'));
    $request->forceFill(['email_hash' => 'hash-value', 'metadata' => ['note' => 'secret note']])->save();

    NotifyOverduePrivacyRequestsAction::run();

    Notification::assertSentOnDemand(
        PrivacyRequestsOverdueNotification::class,
        function (PrivacyRequestsOverdueNotification $notification, array $channels, AnonymousNotifiable $notifiable): bool {
            $rendered = json_encode($notification->toMail($notifiable)->toArray(), JSON_THROW_ON_ERROR);

            expect($rendered)->toContain('PR-LATE')->not->toContain('hash-value')->not->toContain('secret note');

            return true;
        },
    );
});

it('runs the overdue alert every day', function (): void {
    $event = collect(app(Schedule::class)->events())
        ->first(static fn ($event): bool => str_contains((string) $event->command, 'privacy:notify-overdue'));

    assert($event instanceof Event);

    expect($event->expression)->toBe('0 0 * * *');
});

it('announces a request again when its deadline is moved past the earlier announcement', function (): void {
    $request = openRequest('PR-EXTENDED', CarbonImmutable::parse('2026-02-20 00:00:00'));

    NotifyOverduePrivacyRequestsAction::run();
    Notification::assertSentOnDemandTimes(PrivacyRequestsOverdueNotification::class, 2);

    // Unchanged deadline: still announced once only.
    $this->travelTo(CarbonImmutable::parse('2026-03-15 08:00:00'));
    expect(NotifyOverduePrivacyRequestsAction::run()->requests)->toBe(0);

    // The operator extends the deadline; it passes without a second email unless re-announced.
    $request->forceFill(['due_at' => CarbonImmutable::parse('2026-04-01 00:00:00')])->save();
    $this->travelTo(CarbonImmutable::parse('2026-03-31 08:00:00'));
    expect(NotifyOverduePrivacyRequestsAction::run()->requests)->toBe(0);

    $this->travelTo(CarbonImmutable::parse('2026-04-02 08:00:00'));
    expect(NotifyOverduePrivacyRequestsAction::run()->requests)->toBe(1);
    Notification::assertSentOnDemandTimes(PrivacyRequestsOverdueNotification::class, 4);

    expect(NotifyOverduePrivacyRequestsAction::run()->requests)->toBe(0);
});

it('tells a site contact only about that site while the global list sees every site', function (): void {
    $siteA = (fn (): int => $this->createPrivacyCenterSite())->call($this);
    $siteB = (fn (): int => $this->createPrivacyCenterSite())->call($this);
    DB::table('sites')->where('id', $siteA)->update(['meta' => json_encode([PrivacyOverdueRecipients::SITE_META_KEY => "a@example.com\nshared@example.com"])]);
    DB::table('sites')->where('id', $siteB)->update(['meta' => json_encode([PrivacyOverdueRecipients::SITE_META_KEY => 'b@example.com'])]);
    config()->set('capell-privacy-center.overdue_alerts.recipients', ['dpo@example.com', 'SHARED@example.com']);

    foreach ([['PR-A', $siteA], ['PR-B', $siteB], ['PR-NO-SITE', null]] as [$reference, $siteId]) {
        openRequest($reference, CarbonImmutable::parse('2026-02-20 00:00:00'))->forceFill(['site_id' => $siteId])->save();
    }

    $result = NotifyOverduePrivacyRequestsAction::run();

    $seen = [];
    foreach (['a@example.com', 'b@example.com', 'dpo@example.com', 'shared@example.com'] as $address) {
        Notification::assertSentOnDemand(
            PrivacyRequestsOverdueNotification::class,
            function (PrivacyRequestsOverdueNotification $notification, array $channels, AnonymousNotifiable $notifiable) use ($address, &$seen): bool {
                if (mb_strtolower($notifiable->routes['mail']) !== $address) {
                    return false;
                }
                $seen[$address] = array_column($notification->requests, 'reference');

                return true;
            },
        );
    }

    expect($result->requests)->toBe(3)->and($result->recipients)->toBe(4)
        ->and($seen['a@example.com'])->toBe(['PR-A'])
        ->and($seen['b@example.com'])->toBe(['PR-B'])
        ->and($seen['dpo@example.com'])->toBe(['PR-A', 'PR-B', 'PR-NO-SITE'])
        ->and($seen['shared@example.com'])->toBe(['PR-A', 'PR-B', 'PR-NO-SITE']);
    Notification::assertSentOnDemandTimes(PrivacyRequestsOverdueNotification::class, 4);

    // Announced once per request, whichever list reached it.
    expect(NotifyOverduePrivacyRequestsAction::run()->requests)->toBe(0);
    Notification::assertSentOnDemandTimes(PrivacyRequestsOverdueNotification::class, 4);
});

it('announces a site request only to its own contacts when no global list is set', function (): void {
    $siteA = (fn (): int => $this->createPrivacyCenterSite())->call($this);
    $siteB = (fn (): int => $this->createPrivacyCenterSite())->call($this);
    DB::table('sites')->where('id', $siteA)->update(['meta' => json_encode([PrivacyOverdueRecipients::SITE_META_KEY => 'a@example.com'])]);
    config()->set('capell-privacy-center.overdue_alerts.recipients', []);
    $log = Log::spy();

    openRequest('PR-A', CarbonImmutable::parse('2026-02-20 00:00:00'))->forceFill(['site_id' => $siteA])->save();
    $orphan = openRequest('PR-B', CarbonImmutable::parse('2026-02-20 00:00:00'));
    $orphan->forceFill(['site_id' => $siteB])->save();

    $result = NotifyOverduePrivacyRequestsAction::run();

    expect($result->requests)->toBe(1)->and($result->unannounced)->toBe(1)
        ->and($orphan->refresh()->overdue_notified_at)->toBeNull();
    Notification::assertSentOnDemandTimes(PrivacyRequestsOverdueNotification::class, 1);
    $log->shouldHaveReceived('warning')->once();
});

it('reads the switch as a boolean from the environment value', function (): void {
    foreach (['1' => true, 'on' => true, 'true' => true, '0' => false, 'off' => false, 'false' => false] as $value => $expected) {
        expect(filter_var($value, FILTER_VALIDATE_BOOLEAN))->toBe($expected);
    }

    putenv('CAPELL_PRIVACY_CENTER_OVERDUE_ALERTS=on');
    $config = require dirname(__DIR__, 2) . '/config/capell-privacy-center.php';
    putenv('CAPELL_PRIVACY_CENTER_OVERDUE_ALERTS');

    expect($config['overdue_alerts']['enabled'])->toBeTrue();
});

/**
 * Replaces the notification dispatcher with one that refuses a single address and records the rest.
 *
 * @return object{sent: list<string>}
 */
function dispatcherRejecting(string $rejected): object
{
    $dispatcher = new class($rejected) implements Dispatcher
    {
        /** @var list<string> */
        public array $sent = [];

        public function __construct(private readonly string $rejected) {}

        public function send($notifiables, $notification): void
        {
            assert($notifiables instanceof AnonymousNotifiable);
            $address = (string) $notifiables->routes['mail'];

            if ($address === $this->rejected) {
                throw new RuntimeException('550 mailbox unavailable: secret message body');
            }

            $this->sent[] = $address;
        }

        /** @param  array<int, string>|null  $channels */
        public function sendNow($notifiables, $notification, ?array $channels = null): void
        {
            $this->send($notifiables, $notification);
        }
    };
    app()->instance(Dispatcher::class, $dispatcher);

    return $dispatcher;
}

it('keeps delivering and stamps the request when one recipient is permanently rejected', function (): void {
    $log = Log::spy();
    config()->set('capell-privacy-center.overdue_alerts.recipients', ['bad@example.com', 'good@example.com']);
    $dispatcher = dispatcherRejecting('bad@example.com');
    $request = openRequest('PR-LATE', CarbonImmutable::parse('2026-02-20 00:00:00'));

    $result = NotifyOverduePrivacyRequestsAction::run();

    expect($dispatcher->sent)->toBe(['good@example.com'])
        ->and($result->requests)->toBe(1)->and($result->recipients)->toBe(1)
        ->and($result->failedRecipients)->toBe(1)->and($result->unsent)->toBe(0)
        ->and($request->refresh()->overdue_notified_at)->not->toBeNull();
    $log->shouldHaveReceived('warning')->once()->withArgs(static fn (string $message, array $context): bool => $context === ['address' => 'bad@example.com', 'error' => RuntimeException::class]);

    // Tomorrow nobody is sent the digest again.
    $this->travelTo(CarbonImmutable::parse('2026-03-02 08:00:00'));
    expect(NotifyOverduePrivacyRequestsAction::run()->requests)->toBe(0)->and($dispatcher->sent)->toBe(['good@example.com']);
});

it('tries a request again when every one of its recipients failed, without disturbing others', function (): void {
    config()->set('capell-privacy-center.overdue_alerts.recipients', []);
    $siteA = (fn (): int => $this->createPrivacyCenterSite())->call($this);
    $siteB = (fn (): int => $this->createPrivacyCenterSite())->call($this);
    DB::table('sites')->where('id', $siteA)->update(['meta' => json_encode([PrivacyOverdueRecipients::SITE_META_KEY => 'bad@example.com'])]);
    DB::table('sites')->where('id', $siteB)->update(['meta' => json_encode([PrivacyOverdueRecipients::SITE_META_KEY => 'good@example.com'])]);
    $dispatcher = dispatcherRejecting('bad@example.com');
    $stuck = openRequest('PR-A', CarbonImmutable::parse('2026-02-20 00:00:00'));
    $stuck->forceFill(['site_id' => $siteA])->save();
    $delivered = openRequest('PR-B', CarbonImmutable::parse('2026-02-20 00:00:00'));
    $delivered->forceFill(['site_id' => $siteB])->save();

    $result = NotifyOverduePrivacyRequestsAction::run();

    expect($dispatcher->sent)->toBe(['good@example.com'])
        ->and($result->requests)->toBe(1)->and($result->unsent)->toBe(1)
        ->and($stuck->refresh()->overdue_notified_at)->toBeNull()
        ->and($delivered->refresh()->overdue_notified_at)->not->toBeNull();

    // Some request reached nobody, so the scheduled run fails visibly.
    $this->runPrivacyReviewCommand('privacy:notify-overdue')->expectsOutputToContain('could not be sent the digest')->assertFailed();
});

it('fails the run and stamps nothing when every recipient is rejected', function (): void {
    config()->set('capell-privacy-center.overdue_alerts.recipients', ['bad@example.com']);
    $dispatcher = dispatcherRejecting('bad@example.com');
    $request = openRequest('PR-LATE', CarbonImmutable::parse('2026-02-20 00:00:00'));

    $this->runPrivacyReviewCommand('privacy:notify-overdue')->assertFailed();

    expect($dispatcher->sent)->toBe([])->and($request->refresh()->overdue_notified_at)->toBeNull();
});

it('succeeds when only some addresses are rejected but every request reached someone', function (): void {
    config()->set('capell-privacy-center.overdue_alerts.recipients', ['bad@example.com', 'good@example.com']);
    dispatcherRejecting('bad@example.com');
    openRequest('PR-LATE', CarbonImmutable::parse('2026-02-20 00:00:00'));

    $this->runPrivacyReviewCommand('privacy:notify-overdue')->assertSuccessful();
});

<?php

declare(strict_types=1);

use Capell\PrivacyCenter\Actions\MarkPrivacyRequestVerifiedAction;
use Capell\PrivacyCenter\Actions\NotifyOverduePrivacyRequestsAction;
use Capell\PrivacyCenter\Actions\SubmitPublicPrivacyRequestAction;
use Capell\PrivacyCenter\Actions\VerifyPublicPrivacyRequestAction;
use Capell\PrivacyCenter\Data\PublicPrivacyRequestData;
use Capell\PrivacyCenter\Enums\PrivacyRequestStatus;
use Capell\PrivacyCenter\Enums\PrivacyRequestType;
use Capell\PrivacyCenter\Filament\Resources\PrivacyRequests\PrivacyRequestResource;
use Capell\PrivacyCenter\Models\PrivacyRequest;
use Capell\PrivacyCenter\Notifications\PrivacyRequestsOverdueNotification;
use Capell\PrivacyCenter\Notifications\PrivacyRequestVerificationNotification;
use Capell\PrivacyCenter\Support\PrivacyRequestDeadline;
use Capell\PrivacyCenter\Tests\PrivacyCenterTestCase;
use Capell\Tests\Support\Filament\AdminSurfaceAssertions;
use Capell\Tests\Support\SchemaStateHarness;
use Carbon\CarbonImmutable;
use Carbon\CarbonInterface;
use Filament\Forms\Components\DateTimePicker;
use Filament\Schemas\Schema;
use Filament\Tables\Columns\TextColumn;
use Illuminate\Notifications\AnonymousNotifiable;
use Illuminate\Support\Facades\Notification;

uses(PrivacyCenterTestCase::class);

/**
 * Submits the public form and returns the request with the single-use token from the emailed link.
 *
 * @return array{0: PrivacyRequest, 1: string}
 */
function submitPublicRequest(PrivacyCenterTestCase $test, int $siteId): array
{
    SubmitPublicPrivacyRequestAction::run(new PublicPrivacyRequestData(PrivacyRequestType::Access, 'person@example.com', $siteId));

    $token = null;
    Notification::assertSentOnDemand(PrivacyRequestVerificationNotification::class, function (PrivacyRequestVerificationNotification $notification) use (&$token): bool {
        $token = basename((string) parse_url($notification->url, PHP_URL_PATH));

        return true;
    });

    return [PrivacyRequest::query()->sole(), (string) $token];
}

beforeEach(function (): void {
    Notification::fake();
    config()->set('capell-privacy-center.overdue_alerts.recipients', ['dpo@example.com']);
    config()->set('capell-privacy-center.privacy_request_due_days', 30);
    $this->travelTo(CarbonImmutable::parse('2026-03-01 09:00:00'));
});

it('starts no deadline for a public request until the visitor confirms it', function (): void {
    $siteId = (fn (): int => $this->createPrivacyCenterSite())->call($this);

    [$request] = submitPublicRequest($this, $siteId);

    expect($request->status)->toBe(PrivacyRequestStatus::Verifying)->and($request->due_at)->toBeNull();

    $this->travelTo(CarbonImmutable::parse('2026-09-01 09:00:00'));

    expect(PrivacyRequest::query()->overdue()->count())->toBe(0)
        ->and(NotifyOverduePrivacyRequestsAction::run()->requests)->toBe(0);
    Notification::assertNotSentTo(new AnonymousNotifiable, PrivacyRequestsOverdueNotification::class);
});

it('sets the deadline from the moment of confirmation and then treats the request as overdue as before', function (): void {
    $siteId = (fn (): int => $this->createPrivacyCenterSite())->call($this);
    [$request, $token] = submitPublicRequest($this, $siteId);

    $this->travelTo(CarbonImmutable::parse('2026-03-01 18:00:00'));
    VerifyPublicPrivacyRequestAction::run($request->reference, $token, $siteId);

    $request->refresh();
    expect($request->status)->toBe(PrivacyRequestStatus::Processing)
        ->and($request->due_at?->toDateTimeString())->toBe('2026-03-31 18:00:00');

    $this->travelTo(CarbonImmutable::parse('2026-03-31 17:00:00'));
    expect(NotifyOverduePrivacyRequestsAction::run()->requests)->toBe(0);

    $this->travelTo(CarbonImmutable::parse('2026-03-31 19:00:00'));
    expect(NotifyOverduePrivacyRequestsAction::run()->requests)->toBe(1);

    // An extended deadline is announced again once it passes.
    $request->forceFill(['due_at' => CarbonImmutable::parse('2026-05-01 00:00:00')])->save();
    $this->travelTo(CarbonImmutable::parse('2026-05-02 08:00:00'));
    expect(NotifyOverduePrivacyRequestsAction::run()->requests)->toBe(1);
});

it('ignores a deadline already stored on a request that is still unverified and restarts it on confirmation', function (): void {
    $siteId = (fn (): int => $this->createPrivacyCenterSite())->call($this);
    [$request, $token] = submitPublicRequest($this, $siteId);
    // A row from before the clock started at confirmation: still Verifying, with a past deadline.
    $request->forceFill(['due_at' => CarbonImmutable::parse('2026-02-01 00:00:00')])->save();

    expect(PrivacyRequest::query()->overdue()->count())->toBe(0)
        ->and(NotifyOverduePrivacyRequestsAction::run()->requests)->toBe(0);

    VerifyPublicPrivacyRequestAction::run($request->reference, $token, $siteId);

    expect($request->refresh()->due_at?->toDateTimeString())->toBe('2026-03-31 09:00:00');
});

it('keeps the deadline of a request opened by staff and only fills a missing one', function (): void {
    $kept = PrivacyRequest::query()->create([
        'reference' => 'PR-KEPT', 'type' => PrivacyRequestType::Access, 'status' => PrivacyRequestStatus::Submitted,
        'submitted_at' => now(), 'due_at' => CarbonImmutable::parse('2026-03-15 00:00:00'),
    ]);
    $missing = PrivacyRequest::query()->create([
        'reference' => 'PR-MISSING', 'type' => PrivacyRequestType::Access, 'status' => PrivacyRequestStatus::Submitted,
        'submitted_at' => now(), 'due_at' => null,
    ]);

    MarkPrivacyRequestVerifiedAction::run($kept);
    MarkPrivacyRequestVerifiedAction::run($missing);

    expect($kept->refresh()->due_at?->toDateTimeString())->toBe('2026-03-15 00:00:00')
        ->and($missing->refresh()->due_at?->toDateTimeString())->toBe('2026-03-31 09:00:00');
});

it('caps the configured deadline so it never passes the end of the timestamp range', function (): void {
    config()->set('capell-privacy-center.privacy_request_due_days', 100000);

    expect(PrivacyRequestDeadline::days())->toBe(PrivacyRequestDeadline::MAX_DAYS)
        ->and(PrivacyRequestDeadline::from(CarbonImmutable::parse('2029-03-01', 'UTC'))->toDateTimeString())->toBe('2038-01-19 03:14:07')
        ->and(PrivacyRequestDeadline::from(CarbonImmutable::parse('2038-01-18 23:00:00', 'America/New_York'))->toDateTimeString())->toBe('2038-01-19 03:14:07')
        ->and(PrivacyRequestDeadline::from(CarbonImmutable::parse('2038-01-18 23:00:00', 'Pacific/Kiritimati'))->toDateTimeString())->toBe('2038-01-19 03:14:07');

    config()->set('capell-privacy-center.privacy_request_due_days', 0);

    expect(PrivacyRequestDeadline::days())->toBe(30);
});

it('shows no deadline and locks the field while a request is awaiting confirmation', function (): void {
    $verifying = PrivacyRequest::query()->create([
        'reference' => 'PR-VERIFYING', 'type' => PrivacyRequestType::Access, 'status' => PrivacyRequestStatus::Verifying,
        'submitted_at' => now(), 'due_at' => CarbonImmutable::parse('2026-02-01 00:00:00'),
    ]);
    $processing = PrivacyRequest::query()->create([
        'reference' => 'PR-PROCESSING', 'type' => PrivacyRequestType::Access, 'status' => PrivacyRequestStatus::Processing,
        'submitted_at' => now(), 'due_at' => CarbonImmutable::parse('2026-04-01 00:00:00'),
    ]);

    $dueField = static function (PrivacyRequest $record): DateTimePicker {
        $schema = PrivacyRequestResource::form(Schema::make(new SchemaStateHarness)->record($record));
        $field = collect($schema->getFlatComponents())->first(static fn ($component): bool => $component instanceof DateTimePicker && $component->getName() === 'due_at');
        assert($field instanceof DateTimePicker);

        return $field;
    };
    $dueColumn = static function (PrivacyRequest $record): ?string {
        $column = collect(PrivacyRequestResource::table(AdminSurfaceAssertions::table())->getColumns())->first(static fn ($column): bool => $column->getName() === 'due_at');
        assert($column instanceof TextColumn);

        $state = $column->record($record)->getState();

        return $state instanceof CarbonInterface ? $state->toDateTimeString() : null;
    };

    $verifyingField = $dueField($verifying);
    $verifyingField->state('2026-02-01 00:00:00')->callAfterStateHydrated();

    expect($verifyingField->getState())->toBeNull()
        ->and($dueField($verifying)->isDisabled())->toBeTrue()
        ->and($dueField($processing)->isDisabled())->toBeFalse()
        ->and($dueColumn($verifying))->toBeNull()
        ->and($dueColumn($processing))->toBe('2026-04-01 00:00:00');
});

<?php

declare(strict_types=1);

use Capell\PrivacyCenter\Actions\ApplyRetentionRuleAction;
use Capell\PrivacyCenter\Actions\BuildPrivacyExportAction;
use Capell\PrivacyCenter\Actions\ClosePrivacyRequestWithoutMatchAction;
use Capell\PrivacyCenter\Actions\LinkPrivacyRequestSubjectAction;
use Capell\PrivacyCenter\Actions\MarkPrivacyRequestFulfilledAction;
use Capell\PrivacyCenter\Actions\MarkPrivacyRequestVerifiedAction;
use Capell\PrivacyCenter\Actions\NotifyPrivacyRequesterOfCompletionAction;
use Capell\PrivacyCenter\Actions\OpenPrivacyRequestAction;
use Capell\PrivacyCenter\Actions\SubmitPublicPrivacyRequestAction;
use Capell\PrivacyCenter\Data\PrivacyRequestData;
use Capell\PrivacyCenter\Data\PublicPrivacyRequestData;
use Capell\PrivacyCenter\Enums\PrivacyRequestStatus;
use Capell\PrivacyCenter\Enums\PrivacyRequestType;
use Capell\PrivacyCenter\Enums\PrivacyVerificationMethod;
use Capell\PrivacyCenter\Enums\RetentionAction;
use Capell\PrivacyCenter\Filament\Resources\PrivacyRequests\PrivacyRequestResource;
use Capell\PrivacyCenter\Models\PrivacyRequest;
use Capell\PrivacyCenter\Models\RetentionRule;
use Capell\PrivacyCenter\Notifications\PrivacyRequestCompletedNotification;
use Capell\PrivacyCenter\Support\PrivacyIdentifier;
use Capell\PrivacyCenter\Support\PrivacySubjectEraserRegistry;
use Capell\PrivacyCenter\Tests\Fixtures\PrivacyCenterSoftDeletingTestSubject;
use Capell\PrivacyCenter\Tests\Fixtures\PrivacyCenterTestSubject;
use Capell\PrivacyCenter\Tests\PrivacyCenterTestCase;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\Relation;
use Illuminate\Foundation\Auth\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Notification;

uses(PrivacyCenterTestCase::class);

beforeEach(function (): void {
    config()->set('capell-privacy-center.request_subjects.model', PrivacyCenterTestSubject::class);
    Notification::fake();
});

/** A public request the visitor has confirmed from the emailed link. */
function confirmedPublicRequest(PrivacyCenterTestCase $test, PrivacyRequestType $type, string $email = 'Person@Example.com'): PrivacyRequest
{
    $siteId = (fn (): int => $this->createPrivacyCenterSite())->call($test);
    SubmitPublicPrivacyRequestAction::run(new PublicPrivacyRequestData(type: $type, email: $email, siteId: $siteId));

    return MarkPrivacyRequestVerifiedAction::run(
        PrivacyRequest::query()->latest('id')->firstOrFail(),
        now(),
        null,
        PrivacyVerificationMethod::EmailConfirmation,
        'Confirmed from the emailed link.',
    );
}

it('keeps the address a public request must be answered at, encrypted at rest', function (): void {
    $request = confirmedPublicRequest($this, PrivacyRequestType::Access);

    $stored = DB::table($request->getTable())->where('id', $request->id)->value('requester_email');

    expect($request->requester_email)->toBe('Person@Example.com')
        ->and($request->email_hash)->toBe(PrivacyIdentifier::hashNullable('person@example.com'))
        ->and($stored)->toBeString()
        ->and(strtolower(is_string($stored) ? $stored : ''))->not->toContain('example.com');
});

it('holds a confirmed public delete request for an account link instead of failing', function (): void {
    $request = confirmedPublicRequest($this, PrivacyRequestType::Delete);

    $result = MarkPrivacyRequestFulfilledAction::run($request);

    expect($result->status)->toBe(PrivacyRequestStatus::Processing)
        ->and($result->fulfilled_at)->toBeNull()
        ->and(data_get($result->workflow_payload, 'requires_manual_review'))->toBeTrue()
        ->and(data_get($result->workflow_payload, 'requires_subject_link'))->toBeTrue();
});

it('holds a confirmed public access request for an account link', function (): void {
    $request = confirmedPublicRequest($this, PrivacyRequestType::Access);

    $result = MarkPrivacyRequestFulfilledAction::run($request);

    expect($result->status)->toBe(PrivacyRequestStatus::Processing)
        ->and(data_get($result->workflow_payload, 'requires_subject_link'))->toBeTrue();
});

it('offers only accounts holding the requester address and fulfils once one is linked', function (PrivacyRequestType $type): void {
    $owner = PrivacyCenterTestSubject::query()->create(['name' => 'Owner', 'email' => 'person@example.com']);
    PrivacyCenterTestSubject::query()->create(['name' => 'Someone else', 'email' => 'other@example.com']);
    PrivacyCenterTestSubject::query()->create(['name' => 'Near miss', 'email' => 'person@example.com.evil']);
    $request = confirmedPublicRequest($this, $type);

    expect(LinkPrivacyRequestSubjectAction::make()->candidates($request)->modelKeys())->toBe([$owner->id]);

    $held = MarkPrivacyRequestFulfilledAction::run($request);
    $linked = LinkPrivacyRequestSubjectAction::run($held, $owner->id);

    expect($linked->subject_id)->toBe($owner->id)
        ->and(data_get($linked->workflow_payload, 'requires_subject_link'))->toBeNull();

    $result = MarkPrivacyRequestFulfilledAction::run($linked);

    expect($result->status)->toBe(PrivacyRequestStatus::Fulfilled)
        ->and($result->requester_email)->toBe('Person@Example.com');
})->with([
    'delete' => [PrivacyRequestType::Delete],
    'access' => [PrivacyRequestType::Access],
]);

it('refuses to link an account that does not hold the requester address', function (): void {
    $stranger = PrivacyCenterTestSubject::query()->create(['name' => 'Stranger', 'email' => 'other@example.com']);
    $request = confirmedPublicRequest($this, PrivacyRequestType::Delete);

    expect(fn (): PrivacyRequest => LinkPrivacyRequestSubjectAction::run($request, $stranger->id))
        ->toThrow(InvalidArgumentException::class);
    expect($request->refresh()->subject_id)->toBeNull();
});

it('refuses to replace a subject that is already linked', function (): void {
    $owner = PrivacyCenterTestSubject::query()->create(['name' => 'Owner', 'email' => 'person@example.com']);
    $request = OpenPrivacyRequestAction::run(
        new PrivacyRequestData(type: PrivacyRequestType::Delete, email: 'person@example.com'),
        subject: PrivacyCenterTestSubject::query()->create(['name' => 'Original', 'email' => 'person@example.com']),
    );

    expect(fn (): PrivacyRequest => LinkPrivacyRequestSubjectAction::run($request, $owner->id))
        ->toThrow(LogicException::class);
});

it('clears the requester address from the subject\'s other requests on erasure but keeps it to confirm this one', function (): void {
    $owner = PrivacyCenterTestSubject::query()->create(['name' => 'Owner', 'email' => 'person@example.com']);
    $earlier = OpenPrivacyRequestAction::run(
        new PrivacyRequestData(type: PrivacyRequestType::Access, email: 'person@example.com'),
        subject: $owner,
    );
    $request = confirmedPublicRequest($this, PrivacyRequestType::Delete);
    $request = LinkPrivacyRequestSubjectAction::run($request, $owner->id);

    $result = MarkPrivacyRequestFulfilledAction::run($request);

    expect($result->status)->toBe(PrivacyRequestStatus::Fulfilled)
        ->and($result->requester_email)->toBe('Person@Example.com')
        ->and($earlier->refresh()->requester_email)->toBeNull();
});

it('clears the requester address when a retention rule anonymises the request', function (): void {
    $request = confirmedPublicRequest($this, PrivacyRequestType::Access);
    $request->forceFill(['status' => PrivacyRequestStatus::Rejected, 'submitted_at' => now()->subYears(2)])->save();

    $rule = RetentionRule::query()->create([
        'site_id' => $request->site_id, 'data_domain' => 'requests', 'record_type' => PrivacyRequest::class,
        'retention_days' => 30, 'action' => RetentionAction::Anonymize, 'is_active' => true,
    ]);

    expect($request->refresh()->requester_email)->toBe('Person@Example.com');

    ApplyRetentionRuleAction::run($rule);

    expect($request->refresh()->requester_email)->toBeNull();
});

it('holds a delete request whose linked subject no longer resolves instead of failing', function (): void {
    $owner = PrivacyCenterTestSubject::query()->create(['name' => 'Owner', 'email' => 'person@example.com']);
    $request = OpenPrivacyRequestAction::run(new PrivacyRequestData(type: PrivacyRequestType::Delete, email: 'person@example.com'), subject: $owner);
    $request->forceFill(['status' => PrivacyRequestStatus::Processing])->save();
    $owner->delete();

    $result = MarkPrivacyRequestFulfilledAction::run($request);

    expect($result->status)->toBe(PrivacyRequestStatus::Processing)
        ->and(data_get($result->workflow_payload, 'requires_manual_review'))->toBeTrue()
        ->and(data_get($result->workflow_payload, 'requires_subject_link'))->toBeNull();
});

it('lets staff link the matching account from the request screen and explains a missing link', function (): void {
    $operator = new class extends User
    {
        public function isGlobalAdmin(): bool
        {
            return true;
        }

        public function hasRole(mixed $role): bool
        {
            return $role === 'super_admin';
        }
    };
    $operator->forceFill(['id' => 7]);
    $this->actingAs($operator);

    $owner = PrivacyCenterTestSubject::query()->create(['name' => 'Owner', 'email' => 'person@example.com']);
    $request = confirmedPublicRequest($this, PrivacyRequestType::Delete);

    PrivacyRequestResource::markFulfilledAction()->record($request)->call();
    expect(data_get($request->refresh()->workflow_payload, 'requires_subject_link'))->toBeTrue();

    $link = PrivacyRequestResource::linkSubjectAction()->record($request);
    expect($link->isVisible())->toBeTrue();

    $link->call(['data' => ['subject_id' => (string) $owner->id]]);

    $request->refresh();
    expect($request->subject_id)->toBe($owner->id)
        ->and(data_get($request->metadata, 'subject_link.linked_by_id'))->toBe(7)
        ->and(PrivacyRequestResource::linkSubjectAction()->record($request)->isVisible())->toBeFalse();
});

it('treats a LIKE wildcard in the requester address literally', function (): void {
    $owner = PrivacyCenterTestSubject::query()->create(['name' => 'Owner', 'email' => 'first_last@example.com']);
    PrivacyCenterTestSubject::query()->create(['name' => 'Wildcard match', 'email' => 'firstxlast@example.com']);
    $request = confirmedPublicRequest($this, PrivacyRequestType::Delete, 'First_Last@example.com');

    expect(LinkPrivacyRequestSubjectAction::make()->candidates($request)->modelKeys())->toBe([$owner->id]);
});

it('cancels an unconfirmed public request and drops its address once the link expires', function (): void {
    $siteId = $this->createPrivacyCenterSite();
    SubmitPublicPrivacyRequestAction::run(new PublicPrivacyRequestData(type: PrivacyRequestType::Delete, email: 'late@example.com', siteId: $siteId));
    SubmitPublicPrivacyRequestAction::run(new PublicPrivacyRequestData(type: PrivacyRequestType::Access, email: 'fresh@example.com', siteId: $siteId));
    [$late, $fresh] = PrivacyRequest::query()->orderBy('id')->get()->all();
    $late->forceFill(['metadata' => ['public_intake' => ['verification_token_hash' => 'x', 'verification_expires_at' => now()->subMinute()->toIso8601String()]]])->save();

    $this->runPrivacyReviewCommand('privacy:apply-retention')->assertSuccessful();

    $late->refresh();
    expect($late->status)->toBe(PrivacyRequestStatus::Cancelled)
        ->and($late->requester_email)->toBeNull()
        ->and(data_get($late->metadata, 'public_intake.verification_token_hash'))->toBeNull()
        ->and($fresh->refresh()->status)->toBe(PrivacyRequestStatus::Verifying)
        ->and($fresh->requester_email)->toBe('fresh@example.com');
});

it('drops the address of a closed request after the contact retention period without any retention rule', function (): void {
    config()->set('capell-privacy-center.request_contact_retention_days', 30);
    $fulfilled = OpenPrivacyRequestAction::run(new PrivacyRequestData(type: PrivacyRequestType::Access, email: 'a@example.com'));
    $fulfilled->forceFill(['status' => PrivacyRequestStatus::Fulfilled, 'fulfilled_at' => now()->subDays(31)])->save();
    $rejected = OpenPrivacyRequestAction::run(new PrivacyRequestData(type: PrivacyRequestType::Access, email: 'b@example.com'));
    $rejected->forceFill(['status' => PrivacyRequestStatus::Rejected, 'rejected_at' => now()->subDays(31)])->save();
    $recent = OpenPrivacyRequestAction::run(new PrivacyRequestData(type: PrivacyRequestType::Access, email: 'c@example.com'));
    $recent->forceFill(['status' => PrivacyRequestStatus::Fulfilled, 'fulfilled_at' => now()->subDays(5)])->save();
    $open = OpenPrivacyRequestAction::run(new PrivacyRequestData(type: PrivacyRequestType::Access, email: 'd@example.com'));
    $open->forceFill(['status' => PrivacyRequestStatus::Processing, 'submitted_at' => now()->subYear()])->save();

    $this->runPrivacyReviewCommand('privacy:apply-retention')->assertSuccessful();

    expect($fulfilled->refresh()->requester_email)->toBeNull()
        ->and($rejected->refresh()->requester_email)->toBeNull()
        ->and($recent->refresh()->requester_email)->toBe('c@example.com')
        ->and($open->refresh()->requester_email)->toBe('d@example.com');
});

it('links an account only once the requester is verified', function (): void {
    PrivacyCenterTestSubject::query()->create(['name' => 'Owner', 'email' => 'person@example.com']);
    $siteId = $this->createPrivacyCenterSite();
    SubmitPublicPrivacyRequestAction::run(new PublicPrivacyRequestData(type: PrivacyRequestType::Delete, email: 'person@example.com', siteId: $siteId));
    $unconfirmed = PrivacyRequest::query()->sole();
    $owner = PrivacyCenterTestSubject::query()->sole();

    expect(PrivacyRequestResource::linkSubjectAction()->record($unconfirmed)->isVisible())->toBeFalse()
        ->and(fn (): PrivacyRequest => LinkPrivacyRequestSubjectAction::run($unconfirmed, $owner->id))->toThrow(LogicException::class);
    expect($unconfirmed->refresh()->subject_id)->toBeNull();
});

it('does not offer linking for a request made before addresses were kept', function (): void {
    $legacy = OpenPrivacyRequestAction::run(new PrivacyRequestData(type: PrivacyRequestType::Delete, email: 'old@example.com'));
    $legacy->forceFill(['status' => PrivacyRequestStatus::Processing, 'requester_email' => null])->save();

    expect(PrivacyRequestResource::linkSubjectAction()->record($legacy)->isVisible())->toBeFalse()
        ->and(data_get(MarkPrivacyRequestFulfilledAction::run($legacy)->workflow_payload, 'requires_subject_link'))->toBeTrue();
});

it('includes the requester address in the person\'s own data copy', function (): void {
    $owner = PrivacyCenterTestSubject::query()->create(['name' => 'Owner', 'email' => 'person@example.com']);
    OpenPrivacyRequestAction::run(new PrivacyRequestData(type: PrivacyRequestType::Access, email: 'person@example.com'), subject: $owner);

    $export = BuildPrivacyExportAction::run($owner);

    expect($export->privacyRequests[0]['requester_email'] ?? null)->toBe('person@example.com');
});

/** The completion mail the requester was sent, rendered, with the request's own reference masked. */
function completionMailFor(PrivacyRequest $request): string
{
    $sent = null;
    Notification::assertSentOnDemand(PrivacyRequestCompletedNotification::class, function (PrivacyRequestCompletedNotification $notification, array $channels, object $notifiable) use ($request, &$sent): bool {
        if ($notification->reference !== $request->reference || data_get($notifiable, 'routes.mail') !== 'Person@Example.com') {
            return false;
        }

        $mail = $notification->toMail($notifiable);
        $sent = $mail->subject . "\n" . (string) $mail->render();

        return true;
    });

    return str_replace($request->reference, '[reference]', (string) $sent);
}

it('emails the confirmed requester when a public delete request for a linked account is fulfilled', function (): void {
    $owner = PrivacyCenterTestSubject::query()->create(['name' => 'Owner', 'email' => 'person@example.com']);
    $request = LinkPrivacyRequestSubjectAction::run(confirmedPublicRequest($this, PrivacyRequestType::Delete), $owner->id);

    $result = MarkPrivacyRequestFulfilledAction::run($request);

    expect($result->status)->toBe(PrivacyRequestStatus::Fulfilled)
        ->and(data_get($result->metadata, 'completion_notice.status'))->toBe('sent');
    Notification::assertSentOnDemand(
        PrivacyRequestCompletedNotification::class,
        static fn (PrivacyRequestCompletedNotification $notification, array $channels, object $notifiable): bool => data_get($notifiable, 'routes.mail') === 'Person@Example.com',
    );
});

// Red before: the email was in the language of the member of staff who finished the request.
it('writes the completion email in the language the requester used', function (bool $hasAccount): void {
    app()->setLocale('de');
    $request = confirmedPublicRequest($this, PrivacyRequestType::Delete);
    app()->setLocale('en');

    if ($hasAccount) {
        $owner = PrivacyCenterTestSubject::query()->create(['name' => 'Owner', 'email' => 'person@example.com']);
        MarkPrivacyRequestFulfilledAction::run(LinkPrivacyRequestSubjectAction::run($request, $owner->id));
    } else {
        ClosePrivacyRequestWithoutMatchAction::run($request);
    }

    Notification::assertSentOnDemand(
        PrivacyRequestCompletedNotification::class,
        static fn (PrivacyRequestCompletedNotification $notification): bool => $notification->locale === 'de',
    );
})->with(['an account was erased' => [true], 'no account uses the address' => [false]]);

it('keeps what was recorded on the request while the completion email was being sent', function (): void {
    $owner = PrivacyCenterTestSubject::query()->create(['name' => 'Owner', 'email' => 'person@example.com']);
    $request = LinkPrivacyRequestSubjectAction::run(confirmedPublicRequest($this, PrivacyRequestType::Delete), $owner->id);
    $fulfilled = MarkPrivacyRequestFulfilledAction::run($request);

    // The action holds the request as it was before delivery; a hold release records its erasure meanwhile.
    $current = PrivacyRequest::query()->whereKey($fulfilled->getKey())->firstOrFail();
    $current->forceFill(['metadata' => [...(array) $current->metadata, 'retained_erased_at.form-builder.legal_hold' => '2026-11-26T12:00:00+00:00']])->save();

    $this->travel(1)->minutes();

    expect(NotifyPrivacyRequesterOfCompletionAction::run($fulfilled))->toBeTrue()
        ->and($current->refresh()->metadata)->toHaveKey('retained_erased_at.form-builder.legal_hold')
        ->and(data_get($current->metadata, 'completion_notice.status'))->toBe('sent');
});

it('closes a confirmed public request when no account uses the address, without failing', function (PrivacyRequestType $type): void {
    $operator = PrivacyCenterTestSubject::query()->create(['name' => 'Operator', 'email' => 'staff@example.org']);
    $request = MarkPrivacyRequestFulfilledAction::run(confirmedPublicRequest($this, $type));
    expect(data_get($request->workflow_payload, 'requires_subject_link'))->toBeTrue();

    $result = ClosePrivacyRequestWithoutMatchAction::run($request, $operator);

    expect($result->status)->toBe(PrivacyRequestStatus::Fulfilled)
        ->and($result->fulfilled_at)->not->toBeNull()
        ->and(data_get($result->workflow_payload, 'outcome'))->toBe('no_matching_person')
        ->and(data_get($result->workflow_payload, 'requires_subject_link'))->toBeNull()
        ->and(data_get($result->workflow_payload, 'requires_manual_review'))->toBeNull()
        ->and(data_get($result->metadata, 'no_matching_person.recorded_by_id'))->toBe($operator->id)
        ->and(data_get($result->metadata, 'completion_notice.status'))->toBe('sent');
    Notification::assertSentOnDemandTimes(PrivacyRequestCompletedNotification::class, 1);
})->with([
    'delete' => [PrivacyRequestType::Delete],
    'access' => [PrivacyRequestType::Access],
]);

it('sends the requester an identical completion email whether or not their data was found', function (PrivacyRequestType $type): void {
    $owner = PrivacyCenterTestSubject::query()->create(['name' => 'Owner', 'email' => 'person@example.com']);
    $withData = LinkPrivacyRequestSubjectAction::run(confirmedPublicRequest($this, $type), $owner->id);
    $withData = MarkPrivacyRequestFulfilledAction::run($withData);
    expect($withData->status)->toBe(PrivacyRequestStatus::Fulfilled);
    $owner->delete();

    $withoutData = ClosePrivacyRequestWithoutMatchAction::run(confirmedPublicRequest($this, $type));

    $found = completionMailFor($withData);
    $notFound = completionMailFor($withoutData);

    expect($found)->not->toBe('')
        ->and($found)->toBe($notFound)
        ->and($found)->not->toContain('no_matching_person')
        ->and($found)->not->toContain('Owner');
})->with([
    'delete' => [PrivacyRequestType::Delete],
    'access' => [PrivacyRequestType::Access],
]);

it('refuses to close a request as unmatched while an account uses the requester address', function (): void {
    PrivacyCenterTestSubject::query()->create(['name' => 'Owner', 'email' => 'PERSON@example.com']);
    $request = confirmedPublicRequest($this, PrivacyRequestType::Delete);

    expect(fn (): PrivacyRequest => ClosePrivacyRequestWithoutMatchAction::run($request))->toThrow(LogicException::class);
    expect($request->refresh()->status)->toBe(PrivacyRequestStatus::Processing);
    Notification::assertSentOnDemandTimes(PrivacyRequestCompletedNotification::class, 0);
});

it('refuses to close an unconfirmed or already linked request as unmatched', function (): void {
    $siteId = $this->createPrivacyCenterSite();
    SubmitPublicPrivacyRequestAction::run(new PublicPrivacyRequestData(type: PrivacyRequestType::Delete, email: 'person@example.com', siteId: $siteId));
    $unconfirmed = PrivacyRequest::query()->sole();
    $linked = OpenPrivacyRequestAction::run(
        new PrivacyRequestData(type: PrivacyRequestType::Delete, email: 'other@example.com'),
        subject: PrivacyCenterTestSubject::query()->create(['name' => 'Other', 'email' => 'other@example.com']),
    );
    $linked->forceFill(['status' => PrivacyRequestStatus::Processing, 'verified_at' => now()])->save();

    expect(ClosePrivacyRequestWithoutMatchAction::applies($unconfirmed))->toBeFalse()
        ->and(ClosePrivacyRequestWithoutMatchAction::applies($linked))->toBeFalse()
        ->and(fn (): PrivacyRequest => ClosePrivacyRequestWithoutMatchAction::run($unconfirmed))->toThrow(LogicException::class)
        ->and(fn (): PrivacyRequest => ClosePrivacyRequestWithoutMatchAction::run($linked))->toThrow(LogicException::class);
});

it('does not email the requester of a request staff opened themselves', function (): void {
    $owner = PrivacyCenterTestSubject::query()->create(['name' => 'Owner', 'email' => 'person@example.com']);
    $request = OpenPrivacyRequestAction::run(new PrivacyRequestData(type: PrivacyRequestType::Delete, email: 'person@example.com'), subject: $owner);
    $request->forceFill(['status' => PrivacyRequestStatus::Processing])->save();

    expect(MarkPrivacyRequestFulfilledAction::run($request)->status)->toBe(PrivacyRequestStatus::Fulfilled);
    Notification::assertSentOnDemandTimes(PrivacyRequestCompletedNotification::class, 0);
});

it('keeps the request finished and tells staff when the completion email cannot be sent', function (): void {
    $request = confirmedPublicRequest($this, PrivacyRequestType::Delete);
    Notification::shouldReceive('route')->andThrow(new RuntimeException('mail transport down'));

    $result = ClosePrivacyRequestWithoutMatchAction::run($request);

    expect($result->status)->toBe(PrivacyRequestStatus::Fulfilled)
        ->and(data_get($result->metadata, 'completion_notice.status'))->toBe('failed')
        ->and(NotifyPrivacyRequesterOfCompletionAction::failed($result))->toBeTrue();
});

it('lets staff close an unmatched request from the request screen', function (): void {
    $operator = new class extends User
    {
        public function isGlobalAdmin(): bool
        {
            return true;
        }

        public function hasRole(mixed $role): bool
        {
            return $role === 'super_admin';
        }
    };
    $operator->forceFill(['id' => 7]);
    $this->actingAs($operator);

    $request = confirmedPublicRequest($this, PrivacyRequestType::Delete);
    $close = PrivacyRequestResource::closeWithoutMatchAction()->record($request);
    expect($close->isVisible())->toBeTrue();

    $close->call();

    $request->refresh();
    expect($request->status)->toBe(PrivacyRequestStatus::Fulfilled)
        ->and(data_get($request->workflow_payload, 'outcome'))->toBe('no_matching_person')
        ->and(data_get($request->metadata, 'no_matching_person.recorded_by_id'))->toBe(7)
        ->and(PrivacyRequestResource::closeWithoutMatchAction()->record($request)->isVisible())->toBeFalse();
});

it('emails the requester only from the call that fulfils the request when two run at once', function (): void {
    $owner = PrivacyCenterTestSubject::query()->create(['name' => 'Owner', 'email' => 'person@example.com']);
    $request = LinkPrivacyRequestSubjectAction::run(confirmedPublicRequest($this, PrivacyRequestType::Access), $owner->id);
    $raced = false;

    // Another worker finishes the request between this call reading it and taking its lock.
    PrivacyRequest::retrieved(static function (PrivacyRequest $retrieved) use ($request, &$raced): void {
        if ($raced || $retrieved->id !== $request->id) {
            return;
        }

        $raced = true;
        DB::table($retrieved->getTable())->where('id', $retrieved->id)->update([
            'status' => PrivacyRequestStatus::Fulfilled->value,
            'fulfilled_at' => now(),
        ]);
    });

    $result = MarkPrivacyRequestFulfilledAction::run($request);

    expect($raced)->toBeTrue()
        ->and($result->status)->toBe(PrivacyRequestStatus::Fulfilled);
    Notification::assertSentOnDemandTimes(PrivacyRequestCompletedNotification::class, 0);

    PrivacyRequest::flushEventListeners();
});

it('sends nothing more when fulfilment is repeated', function (): void {
    $owner = PrivacyCenterTestSubject::query()->create(['name' => 'Owner', 'email' => 'person@example.com']);
    $request = LinkPrivacyRequestSubjectAction::run(confirmedPublicRequest($this, PrivacyRequestType::Access), $owner->id);

    MarkPrivacyRequestFulfilledAction::run($request);
    MarkPrivacyRequestFulfilledAction::run($request);

    Notification::assertSentOnDemandTimes(PrivacyRequestCompletedNotification::class, 1);
});

it('refuses to close a request as unmatched while a soft-deleted account still holds the address', function (): void {
    config()->set('capell-privacy-center.request_subjects.model', PrivacyCenterSoftDeletingTestSubject::class);
    $deleted = PrivacyCenterSoftDeletingTestSubject::query()->create(['name' => 'Deleted', 'email' => 'person@example.com']);
    $deleted->delete();
    $request = confirmedPublicRequest($this, PrivacyRequestType::Delete);

    expect(LinkPrivacyRequestSubjectAction::make()->candidates($request)->modelKeys())->toBe([$deleted->id])
        ->and(fn (): PrivacyRequest => ClosePrivacyRequestWithoutMatchAction::run($request))->toThrow(LogicException::class);
    expect($request->refresh()->status)->toBe(PrivacyRequestStatus::Processing);
    Notification::assertSentOnDemandTimes(PrivacyRequestCompletedNotification::class, 0);
});

it('matches an account however the address case, composition or domain form differs', function (string $stored, string $requested): void {
    $owner = PrivacyCenterTestSubject::query()->create(['name' => 'Owner', 'email' => $stored]);
    PrivacyCenterTestSubject::query()->create(['name' => 'Plus', 'email' => 'jane+news@example.com']);
    $request = confirmedPublicRequest($this, PrivacyRequestType::Delete, $requested);

    expect(LinkPrivacyRequestSubjectAction::make()->candidates($request)->modelKeys())->toBe([$owner->id])
        ->and(fn (): PrivacyRequest => ClosePrivacyRequestWithoutMatchAction::run($request))->toThrow(LogicException::class);
})->with([
    'unicode stored, punycode requested' => ['jane@bücher.example', 'jane@xn--bcher-kva.example'],
    'punycode stored, unicode requested' => ['jane@xn--bcher-kva.example', 'Jane@Bücher.example'],
    'decomposed stored, composed requested' => ["jose\u{0301}@example.com", 'josé@example.com'],
    'upper case stored' => ['JANE@EXAMPLE.COM', 'jane@example.com'],
]);

it('keeps plus addresses distinct from the plain address', function (): void {
    PrivacyCenterTestSubject::query()->create(['name' => 'Plus', 'email' => 'jane+news@example.com']);
    $request = confirmedPublicRequest($this, PrivacyRequestType::Delete, 'jane@example.com');

    expect(LinkPrivacyRequestSubjectAction::make()->candidates($request))->toBeEmpty();
});

it('fulfils a delete request linked to a soft-deleted subject and erases its contributed data', function (): void {
    Relation::morphMap([PrivacyCenterSoftDeletingTestSubject::class => PrivacyCenterSoftDeletingTestSubject::class]);
    config()->set('capell-privacy-center.request_subjects.model', PrivacyCenterSoftDeletingTestSubject::class);
    $subject = PrivacyCenterSoftDeletingTestSubject::query()->create(['name' => 'Deleted', 'email' => 'person@example.com']);
    $request = confirmedPublicRequest($this, PrivacyRequestType::Delete);
    $subject->delete();
    $request = LinkPrivacyRequestSubjectAction::run($request, $subject->id);
    $erased = false;
    app(PrivacySubjectEraserRegistry::class)->register('soft-subject-data', static function (Model $resolved) use ($subject, &$erased): int {
        expect($resolved->is($subject))->toBeTrue();
        $erased = true;
        $resolved->forceFill(['name' => 'Erased', 'email' => null])->save();

        return 1;
    });

    $result = MarkPrivacyRequestFulfilledAction::run($request->fresh());

    expect($result->status)->toBe(PrivacyRequestStatus::Fulfilled)
        ->and($erased)->toBeTrue()
        ->and($subject->refresh()->getAttribute('email'))->toBeNull();
});

<?php

declare(strict_types=1);

use Capell\PrivacyCenter\Actions\MarkPrivacyRequestFulfilledAction;
use Capell\PrivacyCenter\Actions\MarkPrivacyRequestVerifiedAction;
use Capell\PrivacyCenter\Actions\OpenPrivacyRequestAction;
use Capell\PrivacyCenter\Actions\RegisterPrivacyReviewCandidatesAction;
use Capell\PrivacyCenter\Data\PrivacyRequestData;
use Capell\PrivacyCenter\Data\PrivacyReviewCandidateData;
use Capell\PrivacyCenter\Enums\PrivacyRequestStatus;
use Capell\PrivacyCenter\Enums\PrivacyRequestType;
use Capell\PrivacyCenter\Enums\PrivacyReviewResolution;
use Capell\PrivacyCenter\Filament\Resources\PrivacyRequests\PrivacyRequestResource;
use Capell\PrivacyCenter\Models\PrivacyRequest;
use Capell\PrivacyCenter\Models\PrivacyReviewCandidate;
use Capell\PrivacyCenter\Models\PrivacyReviewDelivery;
use Capell\PrivacyCenter\Support\PrivacySubjectEraserRegistry;
use Capell\PrivacyCenter\Tests\Fixtures\PrivacyCenterTestSubject;
use Capell\PrivacyCenter\Tests\PrivacyCenterTestCase;
use Filament\Actions\Action;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Contracts\Support\Htmlable;
use Illuminate\Contracts\View\View;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Foundation\Auth\User;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\ValidationException;
use PHPUnit\Framework\Assert;

require_once __DIR__ . '/../autoload.php';
uses(PrivacyCenterTestCase::class);

beforeEach(function (): void {
    $this->operator = new User;
    $this->operator->forceFill(['id' => 77]);
    $this->operator->exists = true;
    $this->actingAs($this->operator);
    Gate::before(static fn (User $user, string $ability): bool => (bool) config('privacy-review-test.allowed', true));
    $this->subject = PrivacyCenterTestSubject::query()->create(['name' => 'Never expose subject content']);
    resolve(PrivacySubjectEraserRegistry::class)->register('legacy', static fn (): int => 0, static fn (): bool => true);
    $this->request = OpenPrivacyRequestAction::run(new PrivacyRequestData(type: PrivacyRequestType::Export), subject: $this->subject);
    MarkPrivacyRequestVerifiedAction::run($this->request);
    expect(MarkPrivacyRequestFulfilledAction::run($this->request)->status)->toBe(PrivacyRequestStatus::Processing);
    $this->candidate = PrivacyReviewCandidate::query()->sole();
});

function privacyReviewWorkflowAction(PrivacyRequest $request): Action
{
    $action = collect(PrivacyRequestResource::privacyRequestWorkflowActions())->first(fn (Action $action): bool => $action->getName() === 'review_candidates');
    Assert::assertInstanceOf(Action::class, $action);

    return $action->record($request);
}

it('reviews identifiers and records a request-bound delivery through the Filament workflow', function (): void {
    $action = privacyReviewWorkflowAction($this->request);
    expect($action->isVisible())->toBeTrue();
    $html = privacyReviewWorkflowHtml($action);
    expect($html)->toContain('legacy', 'unscoped')->not->toContain($this->subject->name);
    $action->call(['data' => ['candidate_id' => $this->candidate->id, 'resolution' => 'delivered', 'case_reference' => 'CASE-EXPORT-1', 'confirmed' => true, 'resolver_id' => 999]]);
    $delivery = PrivacyReviewDelivery::query()->sole();
    expect($delivery->privacy_request_id)->toBe($this->request->id)
        ->and($delivery->resolver_id)->toBe(77)
        ->and($delivery->case_reference)->toBe('CASE-EXPORT-1')
        ->and($this->candidate->refresh()->resolution)->toBeNull()
        ->and(MarkPrivacyRequestFulfilledAction::run($this->request)->status)->toBe(PrivacyRequestStatus::Fulfilled);
    $next = OpenPrivacyRequestAction::run(new PrivacyRequestData(type: PrivacyRequestType::Export), subject: $this->subject);
    MarkPrivacyRequestVerifiedAction::run($next);
    expect(MarkPrivacyRequestFulfilledAction::run($next)->status)->toBe(PrivacyRequestStatus::Processing);
});

it('records a durable decision and its signed-in resolver without releasing other candidates', function (): void {
    RegisterPrivacyReviewCandidatesAction::run($this->subject, [new PrivacyReviewCandidateData('other', 'order', 42, 'email_match')]);
    $action = privacyReviewWorkflowAction($this->request);
    $action->call(['data' => ['candidate_id' => $this->candidate->id, 'resolution' => 'unrelated', 'case_reference' => 'CASE-REVIEW-1', 'confirmed' => true]]);
    expect($this->candidate->refresh()->resolution)->toBe(PrivacyReviewResolution::Unrelated)
        ->and($this->candidate->resolver_id)->toBe(77)
        ->and($this->candidate->resolved_via)->toBe('admin')
        ->and($this->candidate->resolution_note)->toBe('CASE-REVIEW-1')
        ->and(MarkPrivacyRequestFulfilledAction::run($this->request)->status)->toBe(PrivacyRequestStatus::Processing);
    expect(privacyReviewWorkflowHtml($action))->toContain('CASE-REVIEW-1');
});

it('denies candidate reads and writes when permission is revoked after opening the action', function (): void {
    $action = privacyReviewWorkflowAction($this->request);
    expect($action->isVisible())->toBeTrue();
    config()->set('privacy-review-test.allowed', false);
    expect($action->isVisible())->toBeFalse();
    expect(fn (): View|Htmlable|null => $action->getModalContent())->toThrow(AuthorizationException::class);
    expect(fn (): mixed => $action->call(['data' => ['candidate_id' => $this->candidate->id, 'resolution' => 'unrelated', 'case_reference' => 'CASE-1', 'confirmed' => true]]))->toThrow(AuthorizationException::class);
    expect($this->candidate->refresh()->resolution)->toBeNull()->and(PrivacyReviewDelivery::query()->count())->toBe(0);
});

it('refuses a candidate belonging to a different request subject', function (): void {
    $other = PrivacyCenterTestSubject::query()->create(['name' => 'Other']);
    RegisterPrivacyReviewCandidatesAction::run($other, [new PrivacyReviewCandidateData('other', 'order', 99, 'email_match')]);
    $foreign = PrivacyReviewCandidate::query()->where('subject_id', $other->id)->sole();
    $action = privacyReviewWorkflowAction($this->request);
    expect(privacyReviewWorkflowHtml($action))->not->toContain('order:99');
    expect(fn (): mixed => $action->call(['data' => ['candidate_id' => $foreign->id, 'resolution' => 'unrelated', 'case_reference' => 'CASE-1', 'confirmed' => true]]))->toThrow(ModelNotFoundException::class);
    expect($foreign->refresh()->resolution)->toBeNull();
});

it('keeps invalid unsupported and unconfirmed decisions held', function (string $resolution, string $reference, bool $confirmed): void {
    $action = privacyReviewWorkflowAction($this->request);
    expect(fn (): mixed => $action->call(['data' => ['candidate_id' => $this->candidate->id, 'resolution' => $resolution, 'case_reference' => $reference, 'confirmed' => $confirmed]]))->toThrow(ValidationException::class);
    expect($this->candidate->refresh()->resolution)->toBeNull()
        ->and(PrivacyReviewDelivery::query()->count())->toBe(0)
        ->and(MarkPrivacyRequestFulfilledAction::run($this->request)->status)->toBe(PrivacyRequestStatus::Processing);
})->with([
    ['linked', 'CASE-1', true],
    ['retain', 'CASE-1', true],
    ['unrelated', 'personal evidence is forbidden', true],
    ['unrelated', 'CASE-1', false],
]);

it('refuses decisions when the request has left processing after the form was opened', function (): void {
    $action = privacyReviewWorkflowAction($this->request);
    $this->request->status = PrivacyRequestStatus::Rejected;
    $this->request->save();

    expect(fn (): mixed => $action->call(['data' => ['candidate_id' => $this->candidate->id, 'resolution' => 'unrelated', 'case_reference' => 'CASE-1', 'confirmed' => true]]))->toThrow(ValidationException::class);
    expect($this->candidate->refresh()->resolution)->toBeNull();
});

function privacyReviewWorkflowHtml(Action $action): string
{
    $content = $action->getModalContent();
    Assert::assertInstanceOf(View::class, $content);

    return $content->render();
}

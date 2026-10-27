<?php

declare(strict_types=1);

use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Database\Eloquent\Factories\HasFactory;

require_once __DIR__ . '/../autoload.php';

use Capell\PrivacyCenter\Actions\MarkPrivacyRequestVerifiedAction;
use Capell\PrivacyCenter\Actions\OpenPrivacyRequestAction;
use Capell\PrivacyCenter\Actions\ResolvePrivacyReviewCandidateAction;
use Capell\PrivacyCenter\Data\PrivacyRequestData;
use Capell\PrivacyCenter\Enums\PrivacyRequestStatus;
use Capell\PrivacyCenter\Enums\PrivacyRequestType;
use Capell\PrivacyCenter\Enums\PrivacyReviewResolution;
use Capell\PrivacyCenter\Filament\Resources\PrivacyRequests\PrivacyRequestResource;
use Capell\PrivacyCenter\Models\PrivacyRequest;
use Capell\PrivacyCenter\Models\PrivacyReviewCandidate;
use Capell\PrivacyCenter\Support\PrivacySubjectEraserRegistry;
use Capell\PrivacyCenter\Tests\Fixtures\PrivacyCenterTestSubject;
use Capell\PrivacyCenter\Tests\PrivacyCenterTestCase;
use Filament\Actions\Action;
use Filament\Notifications\NotificationsServiceProvider;
use Illuminate\Contracts\Support\Htmlable;
use Illuminate\Foundation\Auth\User;

uses(PrivacyCenterTestCase::class);

it('distinguishes immediate erasure from recording completion for every request type', function (PrivacyRequestType $type): void {
    $request = new PrivacyRequest(['reference' => 'PR-EXPLANATION', 'type' => $type, 'status' => PrivacyRequestStatus::Processing]);
    $action = PrivacyRequestResource::markFulfilledAction()->record($request);
    $delete = $type === PrivacyRequestType::Delete;
    expect($action->getColor())->toBe($delete ? 'danger' : 'success')
        ->and($action->getLabel())->toBe(__('capell-privacy-center::privacy.admin.actions.' . ($delete ? 'erase_and_fulfil' : 'record_fulfilment')))
        ->and(privacyFulfilmentModalDescription($action))->toContain($request->reference)
        ->and(privacyFulfilmentModalDescription($action))->toContain(__('capell-privacy-center::privacy.privacy_request_types.' . $type->value));
})->with(PrivacyRequestType::cases());

it('keeps erasure guarded when an authorised operator confirms the explained action', function (): void {
    app()->register(NotificationsServiceProvider::class);
    $operator = new class extends User
    {
        /** @use HasFactory<Factory<static>> */
        use HasFactory;

        public function isGlobalAdmin(): bool
        {
            return true;
        }

        public function hasRole(mixed $role): bool
        {
            return $role === 'super_admin';
        }
    };
    $this->actingAs($operator);
    $subject = PrivacyCenterTestSubject::query()->create(['name' => 'Private subject']);
    $request = OpenPrivacyRequestAction::run(new PrivacyRequestData(type: PrivacyRequestType::Delete), subject: $subject);
    $action = PrivacyRequestResource::markFulfilledAction()->record($request);
    expect($action->isVisible())->toBeFalse();
    expect(fn (): mixed => $action->call())->toThrow(LogicException::class);
    MarkPrivacyRequestVerifiedAction::run($request);
    $action = PrivacyRequestResource::markFulfilledAction()->record($request);
    expect($action->isAuthorized())->toBeTrue()
        ->and(privacyFulfilmentModalDescription($action))->not->toContain($subject->name);
    $registry = resolve(PrivacySubjectEraserRegistry::class);
    $erased = false;
    $registry->register('explanation-test', static function () use (&$erased): int {
        $erased = true;

        return 1;
    }, static fn (): bool => true);
    $action->call();
    expect($request->refresh()->status)->toBe(PrivacyRequestStatus::Processing)
        ->and($request->fulfilled_at)->toBeNull()
        ->and($erased)->toBeFalse();
    ResolvePrivacyReviewCandidateAction::run(
        PrivacyReviewCandidate::query()->sole(),
        PrivacyReviewResolution::Unrelated,
        $subject,
        'CASE-EXPLANATION',
    );
    $registry->register('explanation-test', static function () use (&$erased): int {
        $erased = true;

        return 1;
    });
    $action->call();
    expect($request->refresh()->status)->toBe(PrivacyRequestStatus::Fulfilled)
        ->and($request->workflow_payload['erasure_completed'] ?? null)->toBeTrue()
        ->and($erased)->toBeTrue();

    $this->actingAs(new class extends User
    {
        /** @use HasFactory<Factory<static>> */
        use HasFactory;

        public function hasRole(mixed $role): bool
        {
            return false;
        }
    });
    expect(PrivacyRequestResource::markFulfilledAction()->record($request)->isAuthorized())->toBeFalse();
});

function privacyFulfilmentModalDescription(Action $action): string
{
    $description = $action->getModalDescription();

    return $description instanceof Htmlable ? $description->toHtml() : ($description ?? '');
}

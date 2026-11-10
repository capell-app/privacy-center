<?php

declare(strict_types=1);

require_once __DIR__ . '/../autoload.php';

use Capell\PrivacyCenter\Enums\PrivacyRequestStatus;
use Capell\PrivacyCenter\Enums\PrivacyRequestType;
use Capell\PrivacyCenter\Enums\PrivacyVerificationMethod;
use Capell\PrivacyCenter\Filament\Resources\PrivacyRequests\PrivacyRequestResource;
use Capell\PrivacyCenter\Filament\Resources\RetentionRules\RetentionRuleResource;
use Capell\PrivacyCenter\Models\PrivacyRequest;
use Capell\PrivacyCenter\Tests\PrivacyCenterTestCase;
use Capell\Tests\Support\Filament\AdminSurfaceAssertions;
use Filament\Actions\Action;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\Relation;
use Illuminate\Foundation\Auth\User;

uses(PrivacyCenterTestCase::class);

function privacyVerificationOperator(bool $authorised): User
{
    $operator = $authorised
        ? new class extends User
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
        }
    : new class extends User
    {
        /** @use HasFactory<Factory<static>> */
        use HasFactory;

        public function hasRole(mixed $role): bool
        {
            return false;
        }
    };
    $operator->forceFill(['id' => $authorised ? 7 : 8]);

    return $operator;
}

function privacyVerificationRequest(): PrivacyRequest
{
    return PrivacyRequest::query()->create([
        'reference' => 'PR-VERIFY-0001',
        'type' => PrivacyRequestType::Export,
        'status' => PrivacyRequestStatus::Submitted,
        'submitted_at' => now(),
    ]);
}

it('refuses privacy request workflow actions to an operator without update permission', function (): void {
    $this->actingAs(privacyVerificationOperator(authorised: false));
    $request = privacyVerificationRequest();

    expect(PrivacyRequestResource::markVerifiedAction()->record($request)->isAuthorized())->toBeFalse()
        ->and(PrivacyRequestResource::rejectAction()->record($request)->isAuthorized())->toBeFalse();
});

it('refuses retention runs to an operator without update permission', function (): void {
    $this->actingAs(privacyVerificationOperator(authorised: false));

    $actions = collect(RetentionRuleResource::table(AdminSurfaceAssertions::table())->getRecordActions())
        ->filter(fn (mixed $action): bool => $action instanceof Action);

    expect($actions)->not->toBeEmpty();

    foreach ($actions as $action) {
        expect($action->isAuthorized())->toBeFalse();
    }
});

it('records who verified a privacy request, how, and on what evidence', function (): void {
    $operator = privacyVerificationOperator(authorised: true);
    Relation::morphMap(['privacy_verification_operator' => $operator::class]);
    $this->actingAs($operator);
    $request = privacyVerificationRequest();

    PrivacyRequestResource::markVerifiedAction()->record($request)->call([
        'data' => [
            'verification_method' => PrivacyVerificationMethod::AccountSession->value,
            'verification_evidence' => 'Signed-in account matched the requester email.',
        ],
    ]);

    $request->refresh();

    expect($request->status)->toBe(PrivacyRequestStatus::Processing)
        ->and($request->verified_at)->not->toBeNull()
        ->and($request->verified_by_id)->toBe(7)
        ->and($request->verified_by_type)->toBe('privacy_verification_operator')
        ->and($request->verification_method)->toBe(PrivacyVerificationMethod::AccountSession)
        ->and($request->verification_evidence)->toBe('Signed-in account matched the requester email.');
});

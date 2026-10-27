<?php

declare(strict_types=1);

use BezhanSalleh\FilamentShield\FilamentShieldServiceProvider;
use Capell\PrivacyCenter\Models\ConsentRecord;
use Capell\PrivacyCenter\Models\PrivacyRequest;
use Capell\PrivacyCenter\Models\PrivacyReviewCandidate;
use Capell\PrivacyCenter\Policies\AbstractPrivacyCenterResourcePolicy;
use Capell\PrivacyCenter\Policies\ConsentPolicyPolicy;
use Capell\PrivacyCenter\Policies\ConsentRecordPolicy;
use Capell\PrivacyCenter\Policies\PolicyAcceptancePolicy;
use Capell\PrivacyCenter\Policies\PrivacyRequestPolicy;
use Capell\PrivacyCenter\Policies\RetentionRulePolicy;
use Capell\PrivacyCenter\Tests\PrivacyCenterTestCase;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Foundation\Auth\User;
use Illuminate\Support\Collection as SupportCollection;
use Illuminate\Support\Facades\Config;

require_once __DIR__ . '/../autoload.php';

uses(PrivacyCenterTestCase::class);

beforeEach(function (): void {
    app()->register(FilamentShieldServiceProvider::class);

    Config::set('filament-shield.permissions.separator', ':');
    Config::set('filament-shield.permissions.case', 'pascal');
});

it('denies privacy center resources to ordinary panel users without permissions', function (): void {
    $user = privacyCenterPolicyActor();

    expect((new ConsentPolicyPolicy)->viewAny($user))->toBeFalse()
        ->and((new ConsentRecordPolicy)->viewAny($user))->toBeFalse()
        ->and((new PolicyAcceptancePolicy)->viewAny($user))->toBeFalse()
        ->and((new PrivacyRequestPolicy)->viewAny($user))->toBeFalse()
        ->and((new RetentionRulePolicy)->viewAny($user))->toBeFalse();
});

it('allows privacy center resource access with matching shield permissions', function (): void {
    $user = privacyCenterPolicyActor([
        privacyCenterPolicyPermission('view_any', 'ConsentPolicy'),
        privacyCenterPolicyPermission('view_any', 'ConsentRecord'),
        privacyCenterPolicyPermission('view_any', 'PolicyAcceptance'),
        privacyCenterPolicyPermission('view_any', 'PrivacyRequest'),
        privacyCenterPolicyPermission('view_any', 'RetentionRule'),
    ]);

    expect((new ConsentPolicyPolicy)->viewAny($user))->toBeTrue()
        ->and((new ConsentRecordPolicy)->viewAny($user))->toBeTrue()
        ->and((new PolicyAcceptancePolicy)->viewAny($user))->toBeTrue()
        ->and((new PrivacyRequestPolicy)->viewAny($user))->toBeTrue()
        ->and((new RetentionRulePolicy)->viewAny($user))->toBeTrue();
});

it('blocks privacy center record access outside assigned sites', function (): void {
    $user = privacyCenterPolicyActor([
        privacyCenterPolicyPermission('view_any', 'PrivacyRequest'),
        privacyCenterPolicyPermission('update', 'PrivacyRequest'),
        privacyCenterPolicyPermission('delete', 'PrivacyRequest'),
    ], assignedSiteIds: collect([10]));
    $record = new PrivacyRequest(['site_id' => 20]);
    $policy = new PrivacyRequestPolicy;

    expect($policy->view($user, $record))->toBeFalse()
        ->and($policy->update($user, $record))->toBeFalse()
        ->and($policy->delete($user, $record))->toBeFalse();
});

it('allows global actors to administer privacy center records', function (): void {
    $user = privacyCenterPolicyActor(roles: ['super_admin'], assignedSiteIds: collect());
    $record = new ConsentRecord(['site_id' => 20]);
    $policy = new ConsentRecordPolicy;

    expect($policy->viewAny($user))->toBeTrue()
        ->and($policy->view($user, $record))->toBeTrue()
        ->and($policy->update($user, $record))->toBeTrue()
        ->and($policy->delete($user, $record))->toBeTrue();
});

/**
 * @param  list<string>  $permissions
 * @param  list<string>  $roles
 * @param  SupportCollection<int, int>|null  $assignedSiteIds
 */
function privacyCenterPolicyActor(array $permissions = [], array $roles = [], ?SupportCollection $assignedSiteIds = null): User
{
    $user = new class extends User
    {
        /** @use HasFactory<Factory<static>> */
        use HasFactory;

        /** @var list<string> */
        public array $permissions = [];

        /** @var list<string> */
        public array $roles = [];

        /** @var SupportCollection<int, int> */
        public SupportCollection $assignedSiteIds;

        public function checkPermissionTo(string $permission): bool
        {
            return in_array($permission, $this->permissions, true);
        }

        public function hasRole(string $role): bool
        {
            return in_array($role, $this->roles, true);
        }

        /** @return SupportCollection<int, int> */
        public function getAssignedSiteIds(): SupportCollection
        {
            return $this->assignedSiteIds;
        }
    };

    $user->permissions = $permissions;
    $user->roles = $roles;
    $user->assignedSiteIds = $assignedSiteIds ?? collect([10]);

    return $user;
}

function privacyCenterPolicyPermission(string $ability, string $subject): string
{
    return (new class($ability, $subject) extends AbstractPrivacyCenterResourcePolicy
    {
        public function __construct(
            private readonly string $ability,
            private readonly string $policySubject,
        ) {}

        public function permissionName(): string
        {
            return self::permission($this->ability, $this->policySubject);
        }

        protected static function subject(): string
        {
            return 'PrivacyRequest';
        }
    })->permissionName();
}

it('requires both view and update permissions and candidate site access to review privacy holds', function (): void {
    $request = new PrivacyRequest(['site_id' => 10, 'subject_type' => 'user', 'subject_id' => 42]);
    $candidate = new PrivacyReviewCandidate;
    $candidate->forceFill(['site_id' => 10, 'subject_type' => 'user', 'subject_id' => 42]);

    $viewer = privacyCenterPolicyActor([privacyCenterPolicyPermission('view_any', 'PrivacyRequest')], assignedSiteIds: collect([10]));
    $reviewer = privacyCenterPolicyActor([privacyCenterPolicyPermission('view_any', 'PrivacyRequest'), privacyCenterPolicyPermission('update', 'PrivacyRequest')], assignedSiteIds: collect([10]));
    $policy = new PrivacyRequestPolicy;
    expect($policy->review($viewer, $request))->toBeFalse()
        ->and($policy->reviewCandidate($reviewer, $request, $candidate))->toBeTrue();
    $candidate->site_id = 20;
    expect($policy->reviewCandidate($reviewer, $request, $candidate))->toBeFalse();
    $candidate->site_id = 10;
    $candidate->subject_id = 43;

    expect($policy->reviewCandidate($reviewer, $request, $candidate))->toBeFalse();
});

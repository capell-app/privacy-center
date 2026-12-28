<?php

declare(strict_types=1);

namespace Capell\PrivacyCenter\Policies;

use Capell\Admin\Policies\Concerns\ResolvesShieldPermission;
use Capell\Admin\Support\SiteScope;
use Capell\Core\Contracts\Permissions\UserAccess;
use Capell\PrivacyCenter\Support\PrivacyCenterSiteScope;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Foundation\Auth\User;
use Throwable;

abstract class AbstractPrivacyCenterResourcePolicy
{
    use ResolvesShieldPermission;

    abstract protected static function subject(): string;

    public function viewAny(User $user): bool
    {
        return $this->hasAnyPermission($user, ['view_any', 'view']);
    }

    public function view(User $user, Model $record): bool
    {
        return $this->hasAnyPermission($user, ['view_any', 'view'])
            && PrivacyCenterSiteScope::actorCanUseSite($user, $this->recordSiteId($record), static::sharedRecordsReadableBySiteStaff());
    }

    public function create(User $user): bool
    {
        return $this->hasPermission($user, 'create');
    }

    public function update(User $user, Model $record): bool
    {
        return $this->hasPermission($user, 'update')
            && $this->canUseRecordSite($user, $record);
    }

    public function delete(User $user, Model $record): bool
    {
        return $this->hasPermission($user, 'delete')
            && $this->canUseRecordSite($user, $record);
    }

    public function deleteAny(User $user): bool
    {
        return $this->hasPermission($user, 'delete_any');
    }

    public function restore(User $user, Model $record): bool
    {
        return $this->hasPermission($user, 'restore')
            && $this->canUseRecordSite($user, $record);
    }

    public function restoreAny(User $user): bool
    {
        return $this->hasPermission($user, 'restore_any');
    }

    public function forceDelete(User $user, Model $record): bool
    {
        return $this->hasPermission($user, 'force_delete')
            && $this->canUseRecordSite($user, $record);
    }

    public function forceDeleteAny(User $user): bool
    {
        return $this->hasPermission($user, 'force_delete_any');
    }

    public function replicate(User $user, Model $record): bool
    {
        return $this->hasPermission($user, 'replicate')
            && $this->canUseRecordSite($user, $record);
    }

    public function reorder(User $user): bool
    {
        return $this->hasPermission($user, 'reorder');
    }

    /**
     * Whether site staff may read records that have no site. Only shared configuration is;
     * personal records without a site stay with global staff.
     */
    protected static function sharedRecordsReadableBySiteStaff(): bool
    {
        return false;
    }

    /**
     * A record without a site applies to every site, so only global staff may change it.
     */
    protected function canUseRecordSite(User $user, Model $record): bool
    {
        return PrivacyCenterSiteScope::actorCanUseSite($user, $this->recordSiteId($record));
    }

    protected function recordSiteId(Model $record): ?int
    {
        $siteId = $record->getAttribute('site_id');

        return is_numeric($siteId) ? (int) $siteId : null;
    }

    /**
     * @param  list<string>  $abilities
     */
    private function hasAnyPermission(User $user, array $abilities): bool
    {
        foreach ($abilities as $ability) {
            if ($this->hasPermission($user, $ability)) {
                return true;
            }
        }

        return false;
    }

    private function hasPermission(User $user, string $ability): bool
    {
        if (SiteScope::isGlobalActor($user)) {
            return true;
        }

        try {
            return resolve(UserAccess::class)->hasPermission($user, self::permission($ability, static::subject()));
        } catch (Throwable) {
            return false;
        }
    }
}

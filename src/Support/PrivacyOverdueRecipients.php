<?php

declare(strict_types=1);

namespace Capell\PrivacyCenter\Support;

use Capell\Admin\Support\Embedded\CapellPeople;
use Capell\Core\Enums\Install\InstallMode;
use Capell\Core\Support\Permissions\PermissionTeamContext;
use Capell\PrivacyCenter\Models\PrivacyRequest;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Config;
use Illuminate\Support\Facades\Gate;

/**
 * Parses the email addresses that receive the overdue privacy request digest, whether they
 * come from configuration or from a site's details tab.
 */
final class PrivacyOverdueRecipients
{
    /** The site meta key holding that site's own contacts. */
    public const string SITE_META_KEY = 'privacy_overdue_recipients';

    public const int MAX_RECIPIENTS = 20;

    /**
     * Accepts a list or a comma, semicolon or line separated string; drops blanks, invalid
     * addresses and duplicates (ignoring case).
     *
     * @return list<string>
     */
    public static function parse(mixed $value): array
    {
        if (is_string($value)) {
            $value = preg_split('/[,;\s]+/', $value) ?: [];
        }

        $addresses = [];

        foreach (is_array($value) ? $value : [] as $address) {
            $address = is_string($address) ? mb_trim($address) : '';

            if ($address !== '' && filter_var($address, FILTER_VALIDATE_EMAIL) !== false) {
                $addresses[mb_strtolower($address)] ??= $address;
                if (count($addresses) >= self::MAX_RECIPIENTS) {
                    break;
                }
            }
        }

        return array_values($addresses);
    }

    /** @return list<string> */
    public static function global(): array
    {
        return self::parse(config('capell-privacy-center.overdue_alerts.recipients', []));
    }

    /**
     * The people who may handle this request, for a site where nobody set an address: a deadline by law
     * must not pass unseen. A role may be held on one site only or on every site, so both are asked.
     *
     * @return list<string>
     */
    public static function whoMayHandle(PrivacyRequest $request): array
    {
        $addresses = [];

        foreach ($request->site_id === null ? [null] : [$request->site_id, null] as $siteId) {
            $addresses = PermissionTeamContext::run($siteId, static function () use ($request, $addresses): array {
                // Read in small parts, and no further than the list of addresses may grow.
                foreach (self::peopleWithRoles($request->site_id)?->lazyById(100) ?? [] as $person) {
                    if (count($addresses) >= self::MAX_RECIPIENTS) {
                        break;
                    }

                    if (Gate::forUser($person)->allows('update', $request)) {
                        $addresses = self::parse([...$addresses, $person->getAttribute('email')]);
                    }
                }

                return $addresses;
            });
        }

        return $addresses;
    }

    /** @return Builder<covariant Model>|null null when the application's accounts hold no roles */
    private static function peopleWithRoles(?int $siteId): ?Builder
    {
        if (InstallMode::isEmbedded()) {
            return CapellPeople::query(siteId: $siteId);
        }

        $model = Config::string('auth.providers.users.model', '');

        if ($model === '' || ! is_subclass_of($model, Model::class) || ! method_exists($model, 'roles') || ! method_exists($model, 'permissions')) {
            return null;
        }

        $person = new $model;

        return $person->newQuery()
            ->where(static fn (Builder $query): Builder => $query->whereHas('roles')->orWhereHas('permissions'));
    }
}

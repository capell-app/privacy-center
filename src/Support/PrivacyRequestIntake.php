<?php

declare(strict_types=1);

namespace Capell\PrivacyCenter\Support;

use Capell\Core\Models\Site;
use Capell\PrivacyCenter\Enums\PrivacyRequestType;

/**
 * The public privacy-request form is off unless the installation turns it on and the site
 * opts in, so a site never starts accepting requests its operators are not watching.
 */
final class PrivacyRequestIntake
{
    /** The site meta flag set from the site's details tab. */
    public const string SITE_META_KEY = 'privacy_request_intake';

    public static function enabledFor(?int $siteId): bool
    {
        if ($siteId === null || ! self::enabledGlobally()) {
            return false;
        }

        $site = Site::query()->whereKey($siteId)->first(['id', 'meta']);

        return $site instanceof Site && self::switchedOnBy($site);
    }

    /** What the site itself chose; the form also needs the installation's own switch. */
    public static function switchedOnBy(Site $site): bool
    {
        return data_get($site->meta, self::SITE_META_KEY) === true;
    }

    public static function enabledGlobally(): bool
    {
        return filter_var(config('capell-privacy-center.request_intake.enabled', false), FILTER_VALIDATE_BOOLEAN);
    }

    /**
     * @return list<PrivacyRequestType>
     */
    public static function types(): array
    {
        $configured = config('capell-privacy-center.request_intake.types', []);
        $types = [];

        foreach (is_array($configured) ? $configured : [] as $value) {
            $type = is_string($value) ? PrivacyRequestType::tryFrom($value) : null;

            if ($type instanceof PrivacyRequestType && ! in_array($type, $types, true)) {
                $types[] = $type;
            }
        }

        return $types;
    }

    public static function verificationHours(): int
    {
        $hours = config('capell-privacy-center.request_intake.verification_expires_after_hours');

        return is_numeric($hours) && (int) $hours > 0 ? (int) $hours : 24;
    }

    public static function tokenHash(string $token): string
    {
        return hash('sha256', 'privacy-request-verification:' . $token);
    }
}

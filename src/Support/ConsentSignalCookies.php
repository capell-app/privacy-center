<?php

declare(strict_types=1);

namespace Capell\PrivacyCenter\Support;

use Capell\PrivacyCenter\Data\ConsentStateData;
use Capell\PrivacyCenter\Enums\CookieCategory;
use Symfony\Component\HttpFoundation\Cookie;

/**
 * One plain cookie per optional category, `capell_consent_<category>=granted`, present only while
 * the visitor's current choice grants that category. Other packages, such as Experiments, read
 * these instead of parsing the Privacy Centre cookie. The public consent runtime keeps them in step
 * on every page, so a choice made under an earlier policy version, a refusal or Global Privacy
 * Control for marketing withdraws them.
 */
final class ConsentSignalCookies
{
    public const string PREFIX = 'capell_consent_';

    /** @return list<string> */
    public static function names(): array
    {
        return array_values(array_map(
            static fn (CookieCategory $category): string => self::PREFIX . $category->value,
            array_filter(CookieCategory::cases(), static fn (CookieCategory $category): bool => $category !== CookieCategory::Essential),
        ));
    }

    /**
     * The signals are host-only. Laravel's cookie() helper would add the session domain, and the
     * consent runtime, which clears signals in the browser, cannot remove a domain cookie it did
     * not set; a domain-wide signal would also leak one site's consent to its sibling subdomains.
     * When a session domain is configured, a domain-wide copy of each withdrawn signal is expired
     * as well.
     *
     * @return list<Cookie>
     */
    public static function forState(ConsentStateData $state): array
    {
        $granted = $state->grantedValues();
        $secure = config('session.secure');
        $secure = is_bool($secure) ? $secure : null;
        $sessionDomain = self::sessionDomain();
        $cookies = [];

        foreach (CookieCategory::cases() as $category) {
            if ($category === CookieCategory::Essential) {
                continue;
            }

            $name = self::PREFIX . $category->value;

            if (in_array($category->value, $granted, true)) {
                $cookies[] = self::make($name, 'granted', time() + self::lifetimeMinutes() * 60, null, $secure);

                continue;
            }

            $cookies[] = self::make($name, '', 1, null, $secure);

            if ($sessionDomain !== null) {
                $cookies[] = self::make($name, '', 1, $sessionDomain, $secure);
            }
        }

        return $cookies;
    }

    public static function lifetimeMinutes(): int
    {
        $days = config('capell-privacy-center.consent.cookie_lifetime_days', 180);

        return 60 * 24 * (is_int($days) && $days > 0 ? $days : 180);
    }

    public static function sessionDomain(): ?string
    {
        $domain = config('session.domain');

        return is_string($domain) && $domain !== '' ? $domain : null;
    }

    // Not HttpOnly: the consent runtime and other packages' scripts read them on cached pages.
    private static function make(string $name, string $value, int $expires, ?string $domain, ?bool $secure): Cookie
    {
        return new Cookie($name, $value, $expires, '/', $domain, $secure, false, false, Cookie::SAMESITE_LAX);
    }
}

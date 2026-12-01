<?php

declare(strict_types=1);

namespace Capell\PrivacyCenter\Support;

/**
 * An opaque reference to the site whose page rendered the consent runtime. It is a keyed hash, never the site's ID, and
 * it is the same for every visitor, so cached pages may carry it.
 *
 * The banner and the preference form post it back with every saved choice, and it is the only thing that picks the site
 * the choice is recorded for. It is public, so the consent endpoint also requires the site it names to be served on the
 * request's own origin. A reference minted under a rotated-out
 * key in app.previous_keys still verifies, so cached pages keep working through a key rotation.
 */
final class ConsentSiteReference
{
    private const string PREFIX = 'capell-privacy-consent-site|';

    public static function for(int $siteId): string
    {
        return self::sign($siteId, self::keys()[0] ?? '');
    }

    /** The preference page for a site: it carries the site's reference, so the page manages that site's consent. */
    public static function preferencesUrl(?int $siteId, bool $absolute = true): string
    {
        return route('capell-privacy-center.consent.show', $siteId !== null ? ['site' => self::for($siteId)] : [], $absolute);
    }

    public static function names(string $reference, int $siteId): bool
    {
        if (preg_match('/^[a-f0-9]{32}$/', $reference) !== 1) {
            return false;
        }

        foreach (self::keys() as $key) {
            if (hash_equals(self::sign($siteId, $key), $reference)) {
                return true;
            }
        }

        return false;
    }

    private static function sign(int $siteId, string $key): string
    {
        return mb_substr(hash_hmac('sha256', self::PREFIX . $siteId, $key), 0, 32);
    }

    /** @return list<string> the current key first, then any previous keys */
    private static function keys(): array
    {
        $previous = config('app.previous_keys');

        return array_values(array_filter(
            [config('app.key'), ...(is_array($previous) ? $previous : [])],
            static fn (mixed $key): bool => is_string($key) && $key !== '',
        ));
    }
}

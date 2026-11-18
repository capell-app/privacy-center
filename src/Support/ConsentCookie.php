<?php

declare(strict_types=1);

namespace Capell\PrivacyCenter\Support;

use Capell\PrivacyCenter\Data\ConsentStateData;
use Capell\PrivacyCenter\Enums\CookieCategory;
use Illuminate\Support\Str;
use JsonException;
use Symfony\Component\HttpFoundation\Cookie;

/**
 * The visitor's consent choice, readable by the public consent runtime so it can gate
 * scripts and embeds on cached pages. It holds no personal data: a random consent ID,
 * the policy version the choice was made under and the granted categories.
 */
final class ConsentCookie
{
    public const string NAME = 'capell_privacy_consent';

    public static function decode(mixed $value): ?ConsentStateData
    {
        if (! is_string($value) || $value === '' || strlen($value) > 1024) {
            return null;
        }

        try {
            $payload = json_decode($value, true, 4, JSON_THROW_ON_ERROR);
        } catch (JsonException) {
            return null;
        }

        if (! is_array($payload) || ! is_string($payload['id'] ?? null) || ! Str::isUuid($payload['id'])) {
            return null;
        }

        $version = $payload['v'] ?? null;
        $categories = [];

        foreach (is_array($payload['c'] ?? null) ? $payload['c'] : [] as $category) {
            $resolved = is_string($category) ? CookieCategory::tryFrom($category) : null;

            if ($resolved !== null && $resolved !== CookieCategory::Essential) {
                $categories[$resolved->value] = $resolved;
            }
        }

        return new ConsentStateData(
            consentId: strtolower($payload['id']),
            policyVersion: is_string($version) && $version !== '' ? $version : null,
            grantedCategories: array_values($categories),
        );
    }

    public static function make(ConsentStateData $state): Cookie
    {
        $value = json_encode([
            'id' => $state->consentId,
            'v' => $state->policyVersion ?? '',
            'c' => $state->grantedValues(),
        ], JSON_THROW_ON_ERROR | JSON_UNESCAPED_SLASHES);

        // Built directly: the cookie() helper falls back to session.domain, which would share consent across subdomains.
        return new Cookie(self::NAME, $value, time() + ConsentSignalCookies::lifetimeMinutes() * 60, '/', null, self::secure(), false, false, Cookie::SAMESITE_LAX);
    }

    /**
     * Expires a copy of the cookie scoped to the configured session domain, left by
     * earlier versions that set it domain-wide. Null when no session domain is configured.
     */
    public static function expireDomainWide(): ?Cookie
    {
        $domain = ConsentSignalCookies::sessionDomain();

        if ($domain === null) {
            return null;
        }

        return new Cookie(self::NAME, '', 1, '/', $domain, self::secure(), false, false, Cookie::SAMESITE_LAX);
    }

    private static function secure(): ?bool
    {
        $secure = config('session.secure');

        return is_bool($secure) ? $secure : null;
    }
}

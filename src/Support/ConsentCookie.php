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

        $days = config('capell-privacy-center.consent.cookie_lifetime_days', 180);

        // Not HttpOnly: the public runtime reads it to decide what may load on cached pages.
        return cookie(self::NAME, $value, 60 * 24 * (is_int($days) && $days > 0 ? $days : 180), '/', null, null, false, false, Cookie::SAMESITE_LAX);
    }
}

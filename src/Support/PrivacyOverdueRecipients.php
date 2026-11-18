<?php

declare(strict_types=1);

namespace Capell\PrivacyCenter\Support;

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
}

<?php

declare(strict_types=1);

namespace Capell\PrivacyCenter\Support;

use Carbon\CarbonImmutable;
use Carbon\CarbonInterface;

/**
 * The response deadline for a privacy request: the configured number of days from the moment
 * the clock starts. For a request from the public form that is when the visitor confirms the
 * request is theirs; for any other request it is when the request was opened.
 */
final class PrivacyRequestDeadline
{
    /** Maximum configured interval; the resulting instant is also clamped to the TIMESTAMP range. */
    public const int MAX_DAYS = 3650;

    public static function days(): int
    {
        $dueDays = config('capell-privacy-center.privacy_request_due_days', 30);

        return is_int($dueDays) && $dueDays > 0 ? min($dueDays, self::MAX_DAYS) : 30;
    }

    public static function from(CarbonInterface $startedAt): CarbonImmutable
    {
        $deadline = CarbonImmutable::instance($startedAt)->addDays(self::days())->utc();
        $lastTimestamp = CarbonImmutable::createFromTimestamp(2147483647, 'UTC');

        return $deadline->greaterThan($lastTimestamp)
            ? $lastTimestamp
            : $deadline;
    }
}

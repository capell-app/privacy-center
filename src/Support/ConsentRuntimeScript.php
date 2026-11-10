<?php

declare(strict_types=1);

namespace Capell\PrivacyCenter\Support;

/** The public consent runtime's source and the versioned URL pages use to load it. */
final class ConsentRuntimeScript
{
    public static function contents(): string
    {
        $script = file_get_contents(__DIR__ . '/../../resources/js/consent-runtime.js');

        return is_string($script) ? $script : '';
    }

    /** Identifies the script's exact bytes, so a cached copy can only ever be the one its URL names. */
    public static function version(): string
    {
        return substr(hash('sha256', self::contents()), 0, 12);
    }

    /** Relative, so it follows the site's own host; the hash changes the URL when the script does. */
    public static function url(): string
    {
        return route('capell-privacy-center.consent.runtime-script', ['v' => self::version()], absolute: false);
    }
}

<?php

declare(strict_types=1);

namespace Capell\PrivacyCenter\Data;

use Spatie\LaravelData\Data;

final class ConsentScriptFindingData extends Data
{
    public function __construct(
        public readonly string $file,
        public readonly int $line,
        // "script" or "iframe".
        public readonly string $element,
        // The third-party host, or null when the address is built at render time.
        public readonly ?string $host,
        // The category or purpose named by data-capell-consent, or null when the element is not gated.
        public readonly ?string $consent,
        // Whether the element waits for consent (a deferred script or frame) rather than loading at once.
        public readonly bool $deferred,
        // Whether the named category or purpose is one the consent runtime knows.
        public readonly bool $knownConsent,
        // Whether the script is written inline and loads a third-party address itself.
        public readonly bool $inline = false,
    ) {}

    /** Loads at once, or names a category the runtime cannot resolve, so a visitor's refusal cannot stop it. */
    public function needsAttention(): bool
    {
        return ! $this->deferred || $this->consent === null || ! $this->knownConsent;
    }
}

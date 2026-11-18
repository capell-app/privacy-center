<?php

declare(strict_types=1);

namespace Capell\PrivacyCenter\Actions;

use Capell\PrivacyCenter\Data\ConsentScriptFindingData;
use Capell\PrivacyCenter\Data\ConsentScriptInventoryData;
use Capell\PrivacyCenter\Enums\CookieCategory;
use FilesystemIterator;
use Lorisleiva\Actions\Concerns\AsFake;
use Lorisleiva\Actions\Concerns\AsObject;
use RecursiveDirectoryIterator;
use RecursiveIteratorIterator;
use SplFileInfo;

/**
 * Lists the third-party scripts and frames written into templates and whether each one waits
 * for the visitor's consent. It reads template source only, never a live site, so the result
 * is the same on every run. Scripts injected at runtime by other scripts are not visible to it.
 *
 * @method static ConsentScriptInventoryData run(?list<string> $paths = null)
 */
final class ScanConsentScriptsAction
{
    use AsFake;
    use AsObject;

    private const string ELEMENT_PATTERN = '/<(script|iframe)\b((?:[^>"\']|"[^"]*"|\'[^\']*\')*)>/i';

    /** @param list<string>|null $paths Directories or files to read; defaults to the application's views. */
    public function handle(?array $paths = null): ConsentScriptInventoryData
    {
        $findings = [];
        $filesScanned = 0;
        $known = $this->knownConsentValues();
        $appHost = $this->appHost();

        foreach ($this->files($paths ?? $this->configuredPaths()) as $file) {
            // capell-security-scan: local-stream reads template source files from the application's own disk
            $contents = (string) file_get_contents($file);
            // Keep line offsets stable while removing markup the browser never executes.
            $contents = preg_replace_callback('/\{\{--[\s\S]*?--\}\}|<!--[\s\S]*?-->/', static fn (array $match): string => str_repeat("\n", substr_count($match[0], "\n")), $contents) ?? $contents;
            $filesScanned++;

            if (preg_match_all(self::ELEMENT_PATTERN, $contents, $matches, PREG_SET_ORDER | PREG_OFFSET_CAPTURE) === false) {
                continue;
            }

            foreach ($matches as $match) {
                $attributes = $match[2][0];
                $element = mb_strtolower($match[1][0]);
                $deferred = $this->isDeferred($element, $attributes);
                $address = $this->attribute($attributes, $deferred ? 'data-src|src' : 'src');
                $consent = $this->attribute($attributes, 'data-capell-consent');
                $inline = false;

                if ($address === null && $element === 'script' && $this->isExecutable($attributes, $deferred)) {
                    // An inline loader (the usual analytics or tag manager snippet) builds its script address itself.
                    $address = $this->externalAddressInBody($contents, (int) $match[0][1] + strlen($match[0][0]), $appHost);
                    $inline = $address !== null;
                }

                if ($address === null || (! $inline && ! $this->isThirdParty($address, $appHost))) {
                    continue;
                }

                $findings[] = new ConsentScriptFindingData(
                    file: $file,
                    line: mb_substr_count(mb_substr($contents, 0, (int) $match[0][1]), "\n") + 1,
                    element: $element,
                    host: $this->host($address),
                    consent: $consent === '' ? null : $consent,
                    deferred: $deferred,
                    knownConsent: $consent !== null && in_array($consent, $known, true),
                    inline: $inline,
                );
            }
        }

        usort($findings, static fn (ConsentScriptFindingData $a, ConsentScriptFindingData $b): int => [$a->file, $a->line] <=> [$b->file, $b->line]);

        return new ConsentScriptInventoryData($findings, $filesScanned);
    }

    /** @return list<string> */
    private function configuredPaths(): array
    {
        $configured = config('capell-privacy-center.scanner.paths');
        $paths = array_values(array_filter(is_array($configured) ? $configured : [], is_string(...)));

        return $paths === [] ? [resource_path('views')] : $paths;
    }

    /**
     * @param  list<string>  $paths
     * @return list<string>
     */
    private function files(array $paths): array
    {
        $files = [];

        foreach ($paths as $path) {
            if (is_file($path)) {
                $files[] = $path;

                continue;
            }

            if (! is_dir($path)) {
                continue;
            }

            foreach (new RecursiveIteratorIterator(new RecursiveDirectoryIterator($path, FilesystemIterator::SKIP_DOTS)) as $file) {
                if ($file instanceof SplFileInfo && preg_match('/\.(blade\.php|html?)$/i', $file->getFilename()) === 1) {
                    $files[] = $file->getPathname();
                }
            }
        }

        $files = array_values(array_unique($files));
        sort($files);

        return $files;
    }

    /** A gated script is a text/plain placeholder; a gated frame keeps its address in data-src. */
    private function isDeferred(string $element, string $attributes): bool
    {
        if ($this->attribute($attributes, 'data-capell-consent') === null) {
            return false;
        }

        return $element === 'iframe'
            ? $this->attribute($attributes, 'data-src') !== null && $this->attribute($attributes, 'src') === null
            : mb_strtolower((string) $this->attribute($attributes, 'type')) === 'text/plain';
    }

    private function attribute(string $attributes, string $names): ?string
    {
        if (preg_match('/(?:^|\s)(?:' . $names . ')\s*=\s*(?:"([^"]*)"|\'([^\']*)\'|([^\s"\'>]+))/i', $attributes, $found) !== 1) {
            return null;
        }

        return mb_trim(($found[1] ?? '') . ($found[2] ?? '') . ($found[3] ?? ''));
    }

    /** A script the browser runs: no type, or a JavaScript type, and not a consent placeholder. */
    private function isExecutable(string $attributes, bool $deferred): bool
    {
        if ($deferred) {
            return true;
        }

        $type = mb_strtolower((string) $this->attribute($attributes, 'type'));

        return in_array($type, ['', 'text/javascript', 'application/javascript', 'module'], true);
    }

    /** The first third-party address written in an inline script's body, or null when it names none. */
    private function externalAddressInBody(string $contents, int $bodyStart, ?string $appHost): ?string
    {
        $end = stripos($contents, '</script', $bodyStart);
        $body = substr($contents, $bodyStart, $end === false ? null : $end - $bodyStart);

        if (preg_match_all('#(?:https?:)?//[a-z0-9][a-z0-9.-]*\.[a-z]{2,}[^\s\'"`)]*#i', $body, $found) === false) {
            return null;
        }

        foreach ($found[0] as $address) {
            if ($this->host($address) !== $appHost) {
                return $address;
            }
        }

        return null;
    }

    private function isThirdParty(string $address, ?string $appHost): bool
    {
        if (preg_match('#^(?:https?:)?//#i', $address) === 1) {
            return $this->host($address) !== $appHost;
        }

        // The application's own helpers always point at this site, however they are written.
        if (preg_match('/^\{\{\s*(?:(?:secure_)?(?:asset|url|route|mix)\(|\\\\?(?:Illuminate\\\\Support\\\\Facades\\\\)?Vite::|\$vite\b)/', $address) === 1) {
            return false;
        }

        // Any other address assembled by the template (for example {{ $url }}) cannot be classified: report it.
        return str_contains($address, '{{') || str_contains($address, '{!!');
    }

    private function host(string $address): ?string
    {
        if (preg_match('#^(?:https?:)?//([^/?\#:]+)#i', $address, $found) !== 1) {
            return null;
        }

        return mb_strtolower($found[1]);
    }

    private function appHost(): ?string
    {
        $url = config('app.url');
        $host = is_string($url) ? parse_url($url, PHP_URL_HOST) : null;

        return is_string($host) ? mb_strtolower($host) : null;
    }

    /** @return list<string> */
    private function knownConsentValues(): array
    {
        $purposes = config('capell-privacy-center.consent.purposes', []);

        return [
            ...array_map(static fn (CookieCategory $category): string => $category->value, CookieCategory::cases()),
            ...array_keys(is_array($purposes) ? $purposes : []),
        ];
    }
}

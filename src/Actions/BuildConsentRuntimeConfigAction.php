<?php

declare(strict_types=1);

namespace Capell\PrivacyCenter\Actions;

use Capell\PrivacyCenter\Enums\CookieCategory;
use Capell\PrivacyCenter\Support\ConsentCookie;
use Illuminate\Http\Request;
use Lorisleiva\Actions\Concerns\AsFake;
use Lorisleiva\Actions\Concerns\AsObject;

/**
 * The public runtime's configuration. It is the same for every visitor to a site, so pages
 * that carry it stay cacheable; the visitor's own choice is read from their cookie.
 *
 * @method static array{version: string, cookie: string, categories: list<string>, purposes: array<string, string>, endpoint: string, preferencesUrl: string} run(Request $request)
 */
final class BuildConsentRuntimeConfigAction
{
    use AsFake;
    use AsObject;

    /**
     * @return array{version: string, cookie: string, categories: list<string>, purposes: array<string, string>, endpoint: string, preferencesUrl: string}
     */
    public function handle(Request $request): array
    {
        $policy = ResolveCurrentCookiePolicyAction::run(ResolveConsentSiteIdAction::run($request));

        return [
            'version' => $policy->version ?? '',
            'cookie' => ConsentCookie::NAME,
            'categories' => array_map(static fn (CookieCategory $category): string => $category->value, CookieCategory::cases()),
            'purposes' => $this->purposes(),
            'endpoint' => route('capell-privacy-center.consent.store', absolute: false),
            'preferencesUrl' => route('capell-privacy-center.consent.show', absolute: false),
        ];
    }

    /** @return array<string, string> */
    private function purposes(): array
    {
        $configured = config('capell-privacy-center.consent.purposes', []);
        $purposes = [];

        foreach (is_array($configured) ? $configured : [] as $purpose => $category) {
            $resolved = is_string($category) ? CookieCategory::tryFrom($category) : null;

            if (is_string($purpose) && $purpose !== '' && $resolved !== null) {
                $purposes[$purpose] = $resolved->value;
            }
        }

        return $purposes;
    }
}

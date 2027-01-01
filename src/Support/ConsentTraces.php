<?php

declare(strict_types=1);

namespace Capell\PrivacyCenter\Support;

use Capell\PrivacyCenter\Data\ConsentStateData;
use Capell\PrivacyCenter\Enums\CookieCategory;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Symfony\Component\HttpFoundation\Cookie;

/**
 * What optional scripts are known to leave in the browser under the site's own address, by category. A name ending in *
 * stands for every name that begins so. When a visitor refuses a category, these cookies and stored entries go. What
 * another company keeps under its own address is out of reach of any website.
 */
final class ConsentTraces
{
    private const array KNOWN = [
        'analytics' => [
            '_ga', '_ga_*', '_gid', '_gat', '_gat_*', '__utm*', '_pk_*', '_hj*', '_clck', '_clsk', '_cltk', 'mp_*', 'ph_*', 'ajs_*',
            'capell_insights_visit', 'capell_insights_visit_id', 'capell_experiment_visitor',
        ],
        'marketing' => ['_fbp', '_fbc', '_gcl_*', '_uet*', '_ttp', '_tt_*', '_pin_*', '_scid*', '_rdt_*', 'li_fat_id', 'hubspotutk', '__hs*'],
    ];

    /** @return array<string, list<string>> */
    public static function byCategory(): array
    {
        $added = config('capell-privacy-center.consent.clear', []);
        $names = [];

        foreach (CookieCategory::cases() as $category) {
            if ($category === CookieCategory::Essential) {
                continue;
            }

            $own = is_array($added) && is_array($added[$category->value] ?? null) ? $added[$category->value] : [];
            $all = array_values(array_unique([...self::KNOWN[$category->value] ?? [], ...array_filter($own, static fn (mixed $name): bool => is_string($name) && trim($name, '* ') !== '')]));

            if ($all !== []) {
                $names[$category->value] = $all;
            }
        }

        return $names;
    }

    /**
     * Cookies a script cannot read are removed with the answer to the choice; the consent runtime removes the others.
     *
     * @return list<Cookie>
     */
    public static function expired(Request $request, ConsentStateData $state): array
    {
        $refused = array_merge(...array_values(array_diff_key(self::byCategory(), array_flip($state->grantedValues()))));
        $cookies = [];

        foreach (array_keys($request->cookies->all()) as $name) {
            if ($refused !== [] && Str::is($refused, (string) $name)) {
                foreach (array_unique([null, ConsentSignalCookies::sessionDomain()]) as $domain) {
                    $cookies[] = new Cookie((string) $name, '', 1, '/', $domain, $request->isSecure(), true, false, Cookie::SAMESITE_LAX);
                }
            }
        }

        return $cookies;
    }
}

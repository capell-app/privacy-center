<?php

declare(strict_types=1);

namespace Capell\PrivacyCenter\Support;

use Capell\Core\Support\Privacy\ConsentSettings;
use Capell\PrivacyCenter\Enums\CookieCategory;
use Illuminate\Http\Request;

/**
 * The browser's opt-out signals: Global Privacy Control (`Sec-GPC: 1`) and Do Not Track
 * (`DNT: 1`). Either one refuses the categories Core lists in
 * capell.privacy.consent.opt_out_signal_categories (analytics and marketing by default),
 * whatever the visitor's saved choice, so Privacy Centre and Core's default runtime agree.
 */
final readonly class ConsentOptOutSignal
{
    public function __construct(
        public bool $globalPrivacyControl,
        public bool $doNotTrack,
    ) {}

    public static function fromRequest(Request $request): self
    {
        return new self(
            globalPrivacyControl: trim((string) $request->header('Sec-GPC')) === '1',
            doNotTrack: trim((string) $request->header('DNT')) === '1',
        );
    }

    public static function none(): self
    {
        return new self(globalPrivacyControl: false, doNotTrack: false);
    }

    /**
     * The categories an opt-out signal refuses. Essential is never among them.
     *
     * @return list<CookieCategory>
     */
    public static function refusableCategories(): array
    {
        $categories = [];

        // Core's settings never include Essential; a category Privacy Centre does not know is skipped.
        foreach (resolve(ConsentSettings::class)->optOutSignalCategories() as $category) {
            $cookieCategory = CookieCategory::tryFrom($category->value);

            if ($cookieCategory !== null) {
                $categories[] = $cookieCategory;
            }
        }

        return $categories;
    }

    public function present(): bool
    {
        return $this->globalPrivacyControl || $this->doNotTrack;
    }

    public function refuses(CookieCategory $category): bool
    {
        return $this->present() && in_array($category, self::refusableCategories(), true);
    }

    /**
     * The categories this request's signal refuses, empty without a signal.
     *
     * @return list<CookieCategory>
     */
    public function refusedCategories(): array
    {
        return $this->present() ? self::refusableCategories() : [];
    }
}

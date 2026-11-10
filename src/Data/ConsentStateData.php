<?php

declare(strict_types=1);

namespace Capell\PrivacyCenter\Data;

use Capell\PrivacyCenter\Enums\CookieCategory;
use Spatie\LaravelData\Data;

/** A visitor's saved choice: which optional categories they granted, under which policy version. */
final class ConsentStateData extends Data
{
    /**
     * @param  list<CookieCategory>  $grantedCategories
     */
    public function __construct(
        public readonly string $consentId,
        public readonly ?string $policyVersion,
        public readonly array $grantedCategories,
    ) {}

    public function isCurrentFor(?string $policyVersion): bool
    {
        return $this->policyVersion === $policyVersion;
    }

    /** @return list<string> */
    public function grantedValues(): array
    {
        $values = array_map(static fn (CookieCategory $category): string => $category->value, $this->grantedCategories);
        sort($values);

        return $values;
    }
}

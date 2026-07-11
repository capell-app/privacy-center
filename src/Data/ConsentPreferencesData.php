<?php

declare(strict_types=1);

namespace Capell\PrivacyCenter\Data;

use Capell\PrivacyCenter\Enums\ConsentDecision;
use Capell\PrivacyCenter\Enums\CookieCategory;
use Override;
use Spatie\LaravelData\Data;

final class ConsentPreferencesData extends Data
{
    /**
     * @param  list<CookieCategory>  $grantedCategories
     */
    public function __construct(
        public readonly array $grantedCategories,
    ) {}

    #[Override]
    public static function from(mixed ...$payloads): static
    {
        $payload = $payloads[0] ?? [];

        if ($payload instanceof self) {
            return $payload;
        }

        if (is_array($payload) && array_key_exists('categories', $payload)) {
            $payload = $payload['categories'];
        }

        return new self(self::categories($payload));
    }

    /**
     * @return list<ConsentRecordData>
     */
    public function consentRecords(): array
    {
        $records = [];

        foreach (CookieCategory::cases() as $category) {
            $records[] = new ConsentRecordData(
                category: $category,
                decision: $this->decisionFor($category),
                evidence: [
                    'surface' => 'public_preferences',
                ],
            );
        }

        return $records;
    }

    public function decisionFor(CookieCategory $category): ConsentDecision
    {
        if ($category === CookieCategory::Essential) {
            return ConsentDecision::Granted;
        }

        return $this->grants($category)
            ? ConsentDecision::Granted
            : ConsentDecision::Denied;
    }

    public function grants(CookieCategory $category): bool
    {
        foreach ($this->grantedCategories as $grantedCategory) {
            if ($grantedCategory === $category) {
                return true;
            }
        }

        return false;
    }

    /**
     * @return list<CookieCategory>
     */
    private static function categories(mixed $categories): array
    {
        if (! is_array($categories)) {
            return [];
        }

        $resolvedCategories = [];

        foreach ($categories as $category) {
            if ($category instanceof CookieCategory) {
                $resolvedCategories[$category->value] = $category;

                continue;
            }

            if (! is_string($category)) {
                continue;
            }

            $resolvedCategory = CookieCategory::tryFrom($category);

            if ($resolvedCategory !== null) {
                $resolvedCategories[$resolvedCategory->value] = $resolvedCategory;
            }
        }

        return array_values($resolvedCategories);
    }
}

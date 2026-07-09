<?php

declare(strict_types=1);

namespace Capell\PrivacyCenter\Support;

use Illuminate\Database\Eloquent\Model;

final class PrivacySubjectEraserRegistry
{
    /** @var array<string, callable(Model): int> */
    private array $erasers = [];

    /**
     * @param  callable(Model): int  $eraser
     */
    public function register(string $key, callable $eraser): void
    {
        $this->erasers[$key] = $eraser;
    }

    public function anonymize(Model $subject): int
    {
        $affectedRecords = 0;

        foreach ($this->erasers as $eraser) {
            $affectedRecords += max(0, $eraser($subject));
        }

        return $affectedRecords;
    }

    /**
     * @return list<string>
     */
    public function registeredKeys(): array
    {
        return array_keys($this->erasers);
    }
}

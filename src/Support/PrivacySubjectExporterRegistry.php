<?php

declare(strict_types=1);

namespace Capell\PrivacyCenter\Support;

use Illuminate\Database\Eloquent\Model;

final class PrivacySubjectExporterRegistry
{
    /** @var array<string, callable(Model): array<string, mixed>> */
    private array $exporters = [];

    /**
     * @param  callable(Model): array<string, mixed>  $exporter
     */
    public function register(string $key, callable $exporter): void
    {
        $this->exporters[$key] = $exporter;
    }

    /**
     * @return array<string, array<string, mixed>>
     */
    public function export(Model $subject): array
    {
        $packageData = [];

        foreach ($this->exporters as $key => $exporter) {
            $exportedData = $exporter($subject);

            if ($exportedData !== []) {
                $packageData[$key] = $exportedData;
            }
        }

        return $packageData;
    }

    /**
     * @return list<string>
     */
    public function registeredKeys(): array
    {
        return array_keys($this->exporters);
    }
}

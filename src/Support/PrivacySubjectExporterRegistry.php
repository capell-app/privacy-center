<?php

declare(strict_types=1);

namespace Capell\PrivacyCenter\Support;

use Capell\Core\Data\Privacy\PrivacyExportSectionData;
use Capell\Core\Support\Privacy\PrivacySubjectRegistry;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Storage;
use InvalidArgumentException;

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
        $coreSections = $this->coreRegistry()->export(PrivacySubjectFactory::forModel($subject));

        foreach ($this->exporters as $key => $exporter) {
            // A package registered with Core exports through Core only, so it is never exported twice.
            if (array_key_exists($key, $this->coreRegistry()->exporters())) {
                continue;
            }

            $exportedData = $exporter($subject);

            if ($exportedData !== []) {
                $packageData[$key] = $exportedData;
            }
        }

        foreach ($coreSections as $key => $section) {
            $packageData[$key] = self::sectionData($section);
        }

        return $packageData;
    }

    /**
     * @return list<string>
     */
    public function registeredKeys(): array
    {
        // Registration order first, then packages registered only with Core.
        return array_values(array_unique([...array_keys($this->exporters), ...array_keys($this->coreRegistry()->exporters())]));
    }

    /**
     * A section without files exports its data as it is. A section with files keeps its data under `data` and puts
     * each file's contents beside it, so the person receives the files themselves rather than internal storage
     * paths, and the section's own data is never overwritten.
     *
     * @return array<string, mixed>
     */
    private static function sectionData(PrivacyExportSectionData $section): array
    {
        if ($section->files === []) {
            return $section->data;
        }

        return [
            'data' => $section->data,
            'files' => array_map(self::exportedFile(...), $section->files),
        ];
    }

    /** @return array{name: string, mime_type?: string, content_base64?: string, unavailable?: true} */
    private static function exportedFile(string $reference): array
    {
        [$disk, $path] = explode(':', $reference, 2);
        $name = basename($path);

        try {
            $storage = Storage::disk($disk);

            if ($storage->exists($path)) {
                $contents = $storage->get($path);
                $mimeType = $storage->mimeType($path);

                if (is_string($contents)) {
                    return [
                        'name' => $name,
                        ...(is_string($mimeType) ? ['mime_type' => $mimeType] : []),
                        'content_base64' => base64_encode($contents),
                    ];
                }
            }
        } catch (InvalidArgumentException) {
            // An unknown disk is reported like a missing file.
        }

        // Named, never located: the export says the file existed without exposing where it was stored.
        return ['name' => $name, 'unavailable' => true];
    }

    private function coreRegistry(): PrivacySubjectRegistry
    {
        return app(PrivacySubjectRegistry::class);
    }
}

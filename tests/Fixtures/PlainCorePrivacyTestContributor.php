<?php

declare(strict_types=1);

namespace Capell\PrivacyCenter\Tests\Fixtures;

use Capell\Core\Contracts\Privacy\PrivacySubjectEraser;
use Capell\Core\Contracts\Privacy\PrivacySubjectExporter;
use Capell\Core\Data\Privacy\PrivacyErasureReceiptData;
use Capell\Core\Data\Privacy\PrivacyExportSectionData;
use Capell\Core\Data\Privacy\PrivacySubject;
use Capell\Core\Enums\PrivacyErasureMode;
use Override;

/** A package that has moved its exporter and eraser to Core but nothing else. */
final class PlainCorePrivacyTestContributor implements PrivacySubjectEraser, PrivacySubjectExporter
{
    public const string KEY = 'plain-uploads';

    public static int $erasures = 0;

    /** @var array<string, mixed> */
    public static array $data = [];

    /** @var list<string> */
    public static array $files = [];

    public static function reset(): void
    {
        self::$erasures = 0;
        self::$data = [];
        self::$files = [];
    }

    #[Override]
    public function contributor(): string
    {
        return self::KEY;
    }

    #[Override]
    public function supports(PrivacySubject $subject): bool
    {
        return $subject->isA(PrivacyCenterTestSubject::class);
    }

    #[Override]
    public function export(PrivacySubject $subject): PrivacyExportSectionData
    {
        return new PrivacyExportSectionData(self::$data, self::$files);
    }

    #[Override]
    public function erase(PrivacySubject $subject, PrivacyErasureMode $mode): PrivacyErasureReceiptData
    {
        self::$erasures++;

        return new PrivacyErasureReceiptData(self::KEY, $mode, 1);
    }

    #[Override]
    public function retainsSuppressionMarker(): bool
    {
        return false;
    }
}

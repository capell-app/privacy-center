<?php

declare(strict_types=1);

namespace Capell\PrivacyCenter\Tests\Fixtures;

use Capell\Core\Contracts\Privacy\PreparesPrivacyErasure;
use Capell\Core\Contracts\Privacy\PrivacyReviewResolutions;
use Capell\Core\Contracts\Privacy\PrivacySubjectEraser;
use Capell\Core\Contracts\Privacy\PrivacySubjectExporter;
use Capell\Core\Contracts\Privacy\ReviewsPrivacyErasure;
use Capell\Core\Data\Privacy\PrivacyErasureReceiptData;
use Capell\Core\Data\Privacy\PrivacyExportSectionData;
use Capell\Core\Data\Privacy\PrivacyReviewCandidateData;
use Capell\Core\Data\Privacy\PrivacySubject;
use Capell\Core\Enums\PrivacyErasureMode;
use Override;
use RuntimeException;

/** A package that registers with Core only: it exports, erases, asks for review and holds an external copy. */
final class CorePrivacyTestContributor implements PreparesPrivacyErasure, PrivacySubjectEraser, PrivacySubjectExporter, ReviewsPrivacyErasure
{
    public const string KEY = 'core-notes';

    public static int $erasures = 0;

    /** @var list<PrivacyReviewCandidateData> */
    public static array $reviewCandidates = [];

    /** @var list<PrivacyReviewCandidateData> */
    public static array $externalCopies = [];

    public static bool $fails = false;

    /** @var array<int, string> */
    public static array $resolutionsSeen = [];

    public static function reset(): void
    {
        self::$erasures = 0;
        self::$reviewCandidates = [];
        self::$externalCopies = [];
        self::$fails = false;
        self::$resolutionsSeen = [];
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
        return new PrivacyExportSectionData(['notes' => ['Prefers email']]);
    }

    #[Override]
    public function erase(PrivacySubject $subject, PrivacyErasureMode $mode): PrivacyErasureReceiptData
    {
        throw_if(self::$fails, RuntimeException::class, 'The notes store is unavailable.');

        self::$resolutionsSeen = resolve(PrivacyReviewResolutions::class)->for($subject, self::KEY, 'note');
        self::$erasures++;

        return new PrivacyErasureReceiptData(self::KEY, $mode, 2);
    }

    #[Override]
    public function retainsSuppressionMarker(): bool
    {
        return false;
    }

    #[Override]
    public function reviewCandidates(PrivacySubject $subject): array
    {
        return self::$reviewCandidates;
    }

    #[Override]
    public function honoursRetainedScopes(): bool
    {
        return true;
    }

    #[Override]
    public function prepareErasure(PrivacySubject $subject): array
    {
        return self::$externalCopies;
    }
}

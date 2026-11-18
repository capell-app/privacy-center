<?php

declare(strict_types=1);

namespace Capell\PrivacyCenter\Tests\Support;

use Capell\Core\Support\Security\PersonalDataSourceScanner;
use FilesystemIterator;
use RecursiveDirectoryIterator;
use RecursiveIteratorIterator;
use SplFileInfo;

/**
 * Finds which packages contribute to the privacy export and erasure registries, so a test can
 * require every contributor to take part on both sides. The scan is static and covers each
 * package's own source, because contributors register from their own providers and the
 * packages are never all installed together in one test application.
 */
final class PrivacyContributorPairing
{
    /** Column definitions that hold a person's identity or contact details; Core's scanner owns the pattern. */
    public const string PERSONAL_DATA_COLUMN_PATTERN = PersonalDataSourceScanner::PERSONAL_DATA_COLUMN_PATTERN;

    /** Laravel's ipAddress() with no name creates an ip_address column. */
    public const string DEFAULT_IP_ADDRESS_COLUMN_PATTERN = PersonalDataSourceScanner::DEFAULT_IP_ADDRESS_COLUMN_PATTERN;

    /** Where a package records why its personal-data columns need no exporter or eraser. */
    public const string OPT_OUT_RECORD = 'docs/decisions/contract-opt-out-privacy.personal-data.md';

    /**
     * @return array<string, array{erase: bool, export: bool}> package directory => registries it contributes to
     */
    public static function scan(string $packagesPath): array
    {
        $contributors = [];

        foreach (glob($packagesPath . '/*/src', GLOB_ONLYDIR) ?: [] as $sourcePath) {
            $package = basename(dirname($sourcePath));

            if ($package === 'privacy-center') {
                continue;
            }

            $erase = false;
            $export = false;

            foreach (new RecursiveIteratorIterator(new RecursiveDirectoryIterator($sourcePath, FilesystemIterator::SKIP_DOTS)) as $file) {
                if (! $file instanceof SplFileInfo || $file->getExtension() !== 'php') {
                    continue;
                }

                $contents = self::withoutComments((string) file_get_contents($file->getPathname()));
                // A registration, not just the name of a contract: Core's tag or PrivacySubjectRegistry
                // call, or Privacy Centre's registry with a register() call beside it.
                $erase = $erase || self::containsAny($contents, ['PrivacySubjectRegistry::ERASER_TAG', '->registerEraser('])
                    || (str_contains($contents, 'PrivacySubjectEraserRegistry') && str_contains($contents, '->register('));
                $export = $export || self::containsAny($contents, ['PrivacySubjectRegistry::EXPORTER_TAG', '->registerExporter('])
                    || (str_contains($contents, 'PrivacySubjectExporterRegistry') && str_contains($contents, '->register('));
            }

            if ($erase || $export) {
                $contributors[$package] = ['erase' => $erase, 'export' => $export];
            }
        }

        ksort($contributors);

        return $contributors;
    }

    /**
     * @param  array<string, array{erase: bool, export: bool}>  $contributors
     * @param  array<string, string>  $exemptions  package directory => the personal data it holds and why one side is not needed
     * @return list<string> one message per contributor that is missing its pair, or exempt without need
     */
    public static function failures(array $contributors, array $exemptions): array
    {
        $failures = [];

        foreach ($contributors as $package => $sides) {
            $paired = $sides['erase'] && $sides['export'];

            if (! $paired && ! isset($exemptions[$package])) {
                $failures[] = sprintf(
                    '%s registers %s but not %s. Add the missing contributor, or list the package as an exemption with the personal data it holds and why that side is not needed.',
                    $package,
                    $sides['erase'] ? 'an erasure contributor' : 'an export contributor',
                    $sides['erase'] ? 'an export contributor' : 'an erasure contributor',
                );
            }

            if ($paired && isset($exemptions[$package])) {
                $failures[] = sprintf('%s is listed as an exemption but now registers both contributors. Remove the exemption.', $package);
            }
        }

        foreach (array_keys($exemptions) as $package) {
            if (! isset($contributors[$package])) {
                $failures[] = sprintf('%s is listed as an exemption but registers no privacy contributor. Remove the exemption.', $package);
            }
        }

        return $failures;
    }

    /**
     * @return array<string, list<string>> package directory => personal-data columns its migrations create
     */
    public static function personalData(string $packagesPath): array
    {
        $packages = [];

        foreach (glob($packagesPath . '/*/database/migrations', GLOB_ONLYDIR) ?: [] as $migrationsPath) {
            $package = basename(dirname($migrationsPath, 2));
            $columns = [];

            foreach (glob($migrationsPath . '/*.php') ?: [] as $migration) {
                $source = (string) file_get_contents($migration);
                preg_match_all(self::PERSONAL_DATA_COLUMN_PATTERN, $source, $matches);

                if (preg_match(self::DEFAULT_IP_ADDRESS_COLUMN_PATTERN, $source) === 1) {
                    $matches[1][] = 'ip_address';
                }

                foreach ($matches[1] as $column) {
                    $columns[$column] = $column;
                }
            }

            if ($columns !== []) {
                sort($columns);
                $packages[$package] = $columns;
            }
        }

        ksort($packages);

        return $packages;
    }

    /**
     * @param  array<string, list<string>>  $personalData  package directory => personal-data columns
     * @param  array<string, array{erase: bool, export: bool}>  $contributors
     * @param  array<string, string>  $exemptions  package directory => why its columns hold no one's personal data, or who handles it instead
     * @param  array<string, string>  $knownGaps  package directory => the personal data it holds that no contributor covers yet
     * @return list<string> one message per package that stores personal data without both contributors, and per stale exemption or gap
     */
    public static function uncoveredPersonalData(array $personalData, array $contributors, array $exemptions, array $knownGaps): array
    {
        $failures = [];

        foreach ($personalData as $package => $columns) {
            $paired = ($contributors[$package]['erase'] ?? false) && ($contributors[$package]['export'] ?? false);

            if (! $paired && ! isset($exemptions[$package]) && ! isset($knownGaps[$package])) {
                $failures[] = sprintf(
                    '%s stores personal data (%s) but does not register both a privacy exporter and an eraser. Implement Core\'s PrivacySubjectExporter and PrivacySubjectEraser for it, or list it as an exemption that says why these columns hold no one\'s personal data.',
                    $package,
                    implode(', ', $columns),
                );
            }

            if ($paired && isset($knownGaps[$package])) {
                $failures[] = sprintf('%s is listed as a known gap but now registers both contributors. Remove it from the known gaps.', $package);
            }
        }

        foreach ([...array_keys($exemptions), ...array_keys($knownGaps)] as $package) {
            if (! isset($personalData[$package])) {
                $failures[] = sprintf('%s is listed for personal data but its migrations create no personal-data column. Remove the entry.', $package);
            }
        }

        return $failures;
    }

    /**
     * Packages that record, in a decision record, why their personal-data columns need no exporter or eraser.
     *
     * @return array<string, string> package directory => the record's reason
     */
    public static function optOutRecords(string $packagesPath): array
    {
        $records = [];

        foreach (glob($packagesPath . '/*/' . self::OPT_OUT_RECORD) ?: [] as $record) {
            $package = basename(dirname($record, 3));
            $reason = preg_match('/^##[ \t]+Reason[ \t]*\R(.*?)(?=^#{1,2}[ \t]|\z)/ms', (string) file_get_contents($record), $match) === 1 ? trim($match[1]) : '';
            $records[$package] = $reason;
        }

        ksort($records);

        return $records;
    }

    private static function withoutComments(string $source): string
    {
        $code = '';
        foreach (token_get_all($source) as $token) {
            if (is_array($token)) {
                if (! in_array($token[0], [T_COMMENT, T_DOC_COMMENT], true)) {
                    $code .= $token[1];
                }
            } else {
                $code .= $token;
            }
        }

        return $code;
    }

    /** @param  list<string>  $needles */
    private static function containsAny(string $contents, array $needles): bool
    {
        foreach ($needles as $needle) {
            if (str_contains($contents, $needle)) {
                return true;
            }
        }

        return false;
    }
}

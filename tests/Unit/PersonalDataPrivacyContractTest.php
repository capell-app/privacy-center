<?php

declare(strict_types=1);

use Capell\PrivacyCenter\Tests\Support\PrivacyContributorPairing;
use Illuminate\Filesystem\Filesystem;

/*
 * A package whose migrations create a column for a person's email address, phone number, name,
 * postal code, IP address or browser (or a hash of one) stores personal data, so it must register
 * a privacy exporter and an eraser: an access request then returns that data and an erasure
 * request removes it. Packages register Core's PrivacySubjectExporter and PrivacySubjectEraser
 * (or, until they move to Core, Privacy Centre's registries).
 *
 * An exemption is a package's decision record (docs/decisions/contract-opt-out-privacy.personal-data.md)
 * saying why the columns hold no one's personal data that a request could find. A
 * known gap names personal data no contributor covers yet; it must be closed, and the test fails
 * once the package contributes so the entry is removed.
 */
it('has a privacy exporter and eraser for every package that stores personal data', function (): void {
    $packages = dirname(__DIR__, 3);

    // Package directory => why its personal-data columns need no exporter or eraser, from the package's own
    // decision record, which Core's companion package contract also honours.
    $exemptions = PrivacyContributorPairing::optOutRecords($packages);

    expect($exemptions)->toHaveKeys(['privacy-center', 'seo-suite', 'search', 'url-manager', 'knowledge-base'])
        ->and(array_filter($exemptions, static fn (string $reason): bool => $reason === ''))->toBe([]);

    // Package directory => the personal data it holds that no contributor covers yet.
    $knownGaps = [
    ];

    $personalData = PrivacyContributorPairing::personalData($packages);

    expect($personalData)->toHaveKeys(['contacts', 'newsletter', 'bookings'])
        ->and(PrivacyContributorPairing::uncoveredPersonalData($personalData, PrivacyContributorPairing::scan($packages), $exemptions, $knownGaps))->toBe([]);
});

it('fails when a package stores personal data without both contributors', function (): void {
    // A plain filesystem: these unit tests boot no application, so facades have no root.
    $files = new Filesystem;
    $packages = sys_get_temp_dir() . '/capell-personal-data-' . bin2hex(random_bytes(4));
    $write = static function (string $package, string $column, string $source = '') use ($files, $packages): void {
        $files->ensureDirectoryExists($packages . '/' . $package . '/database/migrations');
        $files->ensureDirectoryExists($packages . '/' . $package . '/src');
        $definition = str_starts_with($column, '->') ? '$table' . $column : '$table->string(\'' . $column . '\')';
        $files->put($packages . '/' . $package . '/database/migrations/create_table.php', '<?php ' . $definition . '->nullable();');
        $files->put($packages . '/' . $package . '/src/Provider.php', '<?php ' . $source);
    };

    $write('core-registry', 'email', '->registerExporter(new Exporter) ->registerEraser(new Eraser)');
    $write('core-tags', 'customer_phone', 'PrivacySubjectRegistry::EXPORTER_TAG PrivacySubjectRegistry::ERASER_TAG');
    $write('legacy-registries', 'ip_address', 'PrivacySubjectEraserRegistry PrivacySubjectExporterRegistry $registry->register(');
    $write('contract-names-only', 'email_address', 'implements PrivacySubjectExporter, PrivacySubjectEraser');
    $write('phone-number', 'phone_number');
    $write('mobile', 'mobile');
    $write('telephone', 'contact_telephone');
    $write('default-ip', '->ipAddress()');
    $write('no-contributor', 'visitor_email_hash');
    $write('export-only', 'first_name', 'PrivacySubjectRegistry::EXPORTER_TAG');
    $write('excused', 'user_agent');
    $write('closed-gap', 'phone', '->registerExporter( ->registerEraser(');
    $write('no-personal-data', 'title');

    try {
        $personalData = PrivacyContributorPairing::personalData($packages);
        $failures = PrivacyContributorPairing::uncoveredPersonalData($personalData, PrivacyContributorPairing::scan($packages), [
            'excused' => 'Crawler patterns.',
            'no-personal-data' => 'Nothing personal.',
        ], [
            'closed-gap' => 'Was not covered.',
        ]);
    } finally {
        $files->deleteDirectory($packages);
    }

    expect(array_keys($personalData))->not->toContain('no-personal-data')
        ->and($failures)->toHaveCount(9)
        ->and(implode("\n", $failures))
        ->toContain('contract-names-only stores personal data (email_address)')
        ->toContain('phone-number stores personal data (phone_number)')
        ->toContain('mobile stores personal data (mobile)')
        ->toContain('telephone stores personal data (contact_telephone)')
        ->toContain('default-ip stores personal data (ip_address)')
        ->toContain('no-contributor stores personal data (visitor_email_hash)')
        ->toContain('export-only stores personal data (first_name)')
        ->toContain('closed-gap is listed as a known gap but now registers both')
        ->toContain('no-personal-data is listed for personal data but its migrations create no personal-data column');
});

<?php

declare(strict_types=1);

use Capell\PrivacyCenter\Tests\Support\PrivacyContributorPairing;
use Illuminate\Filesystem\Filesystem;

/*
 * Every package that contributes to the privacy export registry must also contribute to the
 * erasure registry, and the other way round, so a subject's data is never returned by an
 * access request yet left behind by an erasure (or erased without being disclosed first).
 *
 * A package may take part on one side only when it holds no personal data the other side would
 * cover. Such an exemption must name the data held, read from the package's code. There are
 * none today: insights holds pseudonymous hashes, landing and referrer URLs and click events,
 * and password-policy holds password history entries, so both contribute an export (without
 * the hashes) as well as an erasure.
 */
it('has an erasure contributor for every export contributor and the other way round', function (): void {
    // Package directory => the personal data it holds and why one side is not needed. None today.
    $exemptions = [];
    $contributors = PrivacyContributorPairing::scan(dirname(__DIR__, 3));

    expect($contributors)->not->toBeEmpty()
        ->and(PrivacyContributorPairing::failures($contributors, $exemptions))->toBe([]);
});

it('fails when a contributor is added without its pair', function (): void {
    // A plain filesystem: these unit tests boot no application, so facades have no root.
    $files = new Filesystem;
    $packages = sys_get_temp_dir() . '/capell-privacy-pairing-' . bin2hex(random_bytes(4));
    $write = static function (string $package, string $registry) use ($files, $packages): void {
        $files->ensureDirectoryExists($packages . '/' . $package . '/src');
        $files->put($packages . '/' . $package . '/src/Provider.php', '<?php ' . $registry . ' $registry->register(');
    };

    $write('both-sides', 'PrivacySubjectEraserRegistry PrivacySubjectExporterRegistry');
    $write('export-only', 'PrivacySubjectExporterRegistry');
    $write('erase-only', 'PrivacySubjectEraserRegistry');
    $write('excused', 'PrivacySubjectEraserRegistry');
    $write('over-excused', 'PrivacySubjectEraserRegistry PrivacySubjectExporterRegistry');

    try {
        $failures = PrivacyContributorPairing::failures(PrivacyContributorPairing::scan($packages), [
            'excused' => 'Erase only for a documented reason.',
            'over-excused' => 'Was erase only.',
            'removed' => 'No longer contributes.',
        ]);
    } finally {
        $files->deleteDirectory($packages);
    }

    expect($failures)->toHaveCount(4)
        ->and(implode("\n", $failures))
        ->toContain('export-only registers an export contributor but not an erasure contributor')
        ->toContain('erase-only registers an erasure contributor but not an export contributor')
        ->toContain('over-excused is listed as an exemption but now registers both')
        ->toContain('removed is listed as an exemption but registers no privacy contributor');
});

<?php

declare(strict_types=1);

use Capell\PrivacyCenter\Actions\ScanConsentScriptsAction;
use Capell\PrivacyCenter\Filament\Extenders\PrivacyCenterSiteSchemaExtender;
use Capell\PrivacyCenter\Support\PrivacyOverdueRecipients;
use Capell\PrivacyCenter\Tests\PrivacyCenterTestCase;
use Capell\PrivacyCenter\Tests\Support\PrivacyContributorPairing;
use Capell\Tests\Support\SchemaStateHarness;
use Filament\Forms\Components\Textarea;
use Filament\Schemas\Schema;
use Illuminate\Filesystem\Filesystem;
use Illuminate\Support\Facades\Validator;

uses(PrivacyCenterTestCase::class);

it('accepts duplicate contact addresses while rejecting invalid or excessive contacts', function (): void {
    $schema = Schema::make(new SchemaStateHarness);
    $components = (new PrivacyCenterSiteSchemaExtender)->extendSiteMetaDetailsComponents($schema, []);
    $contacts = array_find($components, static fn (mixed $component): bool => $component instanceof Textarea
        && $component->getName() === PrivacyOverdueRecipients::SITE_META_KEY);
    throw_unless($contacts instanceof Textarea, LogicException::class, 'The contact field is missing.');
    $rules = $contacts->getValidationRules();
    $key = PrivacyOverdueRecipients::SITE_META_KEY;

    expect(Validator::make([$key => 'dpo@example.com, DPO@example.com'], [$key => $rules])->fails())->toBeFalse()
        ->and(Validator::make([$key => 'not-an-address'], [$key => $rules])->fails())->toBeTrue();
    $many = array_map(static fn (int $i): string => 'dpo' . $i . '@example.com', range(1, 21));
    expect(Validator::make([$key => implode(',', $many)], [$key => $rules])->fails())->toBeTrue()
        ->and(PrivacyOverdueRecipients::parse($many))->toHaveCount(20);
});

it('finds unquoted subdomain scripts but ignores HTML and Blade comments', function (): void {
    config()->set('app.url', 'https://example.test');
    $path = tempnam(sys_get_temp_dir(), 'consent-safety-');
    file_put_contents($path, '<!-- <script src="https://comment.test/a.js"></script> -->'
        . '{{-- <iframe src="https://blade-comment.test/frame"></iframe> --}}'
        . '<script src=https://cdn.example.test/a.js></script>');
    try {
        $findings = ScanConsentScriptsAction::run([$path])->findings;
        expect($findings)->toHaveCount(1)->and($findings[0]->host)->toBe('cdn.example.test');
    } finally {
        unlink($path);
    }
});

it('does not treat commented contributor registrations as a privacy contract', function (): void {
    $files = new Filesystem;
    $path = sys_get_temp_dir() . '/privacy-comment-' . bin2hex(random_bytes(4));
    $files->ensureDirectoryExists($path . '/commented/src');
    $files->put($path . '/commented/src/Provider.php', '<?php /* PrivacySubjectRegistry::EXPORTER_TAG PrivacySubjectRegistry::ERASER_TAG */');
    try {
        expect(PrivacyContributorPairing::scan($path))->toBe([]);
    } finally {
        $files->deleteDirectory($path);
    }
});

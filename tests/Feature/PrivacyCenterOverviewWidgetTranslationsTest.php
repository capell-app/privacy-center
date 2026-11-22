<?php

declare(strict_types=1);

use Capell\PrivacyCenter\Tests\PrivacyCenterTestCase;

uses(PrivacyCenterTestCase::class);

it('resolves the privacy overview widget labels in English instead of showing translation keys', function (string $key, string $label): void {
    expect(trans('capell-privacy-center::privacy.admin.widgets.' . $key, [], 'en'))->toBe($label);
})->with([
    'consent records' => ['consent_records', 'Consent records'],
    'granted consents' => ['granted_consents', 'Granted consents'],
    'open privacy requests' => ['open_privacy_requests', 'Open privacy requests'],
    'active retention rules' => ['active_retention_rules', 'Active retention rules'],
]);

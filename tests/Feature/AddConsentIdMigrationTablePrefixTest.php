<?php

declare(strict_types=1);

use Capell\PrivacyCenter\Tests\PrivacyCenterTestCase;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

uses(PrivacyCenterTestCase::class);

function migrateConsentIdUp(): void
{
    $migration = require dirname(__DIR__, 2) . '/database/migrations/2026_11_04_000001_add_consent_id_to_privacy_consent_records_table.php';
    $migration->up();
}

function migrateConsentIdDown(): void
{
    $migration = require dirname(__DIR__, 2) . '/database/migrations/2026_11_04_000001_add_consent_id_to_privacy_consent_records_table.php';
    $migration->down();
}

/** @return list<string> */
function consentRecordIndexNames(string $table): array
{
    return array_column(Schema::getIndexes($table), 'name');
}

it('adds the consent id and its index to the prefixed consent records table, once, and removes them on rollback', function (): void {
    config(['capell.database.table_prefix' => 'cp_']);
    Schema::create('cp_privacy_consent_records', function (Blueprint $table): void {
        $table->id();
        $table->string('policy_version')->nullable();
        $table->dateTime('decided_at')->nullable();
    });

    migrateConsentIdUp();
    migrateConsentIdUp();

    expect(Schema::hasColumn('cp_privacy_consent_records', 'consent_id'))->toBeTrue()
        ->and(consentRecordIndexNames('cp_privacy_consent_records'))->toContain('cp_privacy_consent_records_consent_idx');

    migrateConsentIdDown();

    expect(Schema::hasColumn('cp_privacy_consent_records', 'consent_id'))->toBeFalse()
        ->and(consentRecordIndexNames('cp_privacy_consent_records'))->not->toContain('cp_privacy_consent_records_consent_idx');
});

it('keeps the unprefixed index name for an install without a table prefix', function (): void {
    config(['capell.database.table_prefix' => '']);

    expect(Schema::hasColumn('privacy_consent_records', 'consent_id'))->toBeTrue()
        ->and(consentRecordIndexNames('privacy_consent_records'))->toContain('privacy_consent_records_consent_idx');

    migrateConsentIdDown();
    expect(Schema::hasColumn('privacy_consent_records', 'consent_id'))->toBeFalse();

    migrateConsentIdUp();
    expect(consentRecordIndexNames('privacy_consent_records'))->toContain('privacy_consent_records_consent_idx');
});

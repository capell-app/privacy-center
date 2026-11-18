<?php

declare(strict_types=1);

use Capell\PrivacyCenter\Tests\PrivacyCenterTestCase;
use Illuminate\Database\QueryException;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

uses(PrivacyCenterTestCase::class);

function runRenameExportDeliveriesMigration(): void
{
    $migration = require dirname(__DIR__, 2) . '/database/migrations/2026_11_11_000001_rename_unprefixed_privacy_export_deliveries_table.php';
    $migration->up();
}

/** The table as the old migration built it: foreign keys point at the unprefixed tables. */
function createLegacyExportDeliveriesTable(bool $nullableDisk = false): void
{
    Schema::dropIfExists('privacy_export_deliveries');
    Schema::create('privacy_export_deliveries', function (Blueprint $table) use ($nullableDisk): void {
        $table->id();
        $table->ulid('token')->unique();
        $table->foreignId('privacy_request_id')->constrained('privacy_requests')->cascadeOnDelete();
        $table->foreignId('site_id')->nullable()->constrained('sites')->cascadeOnDelete();
        $table->nullableMorphs('created_by', 'privacy_export_deliveries_creator_idx');
        $nullableDisk ? $table->string('disk')->nullable() : $table->string('disk');
        $table->string('path');
        $table->dateTime('expires_at')->index();
        $table->unsignedInteger('max_downloads');
        $table->unsignedInteger('download_count')->default(0);
        $table->timestamps();
    });
}

function seedLegacyExportDelivery(string $table, int $requestId, string $token): void
{

    DB::table($table)->insert([
        'token' => $token,
        'privacy_request_id' => $requestId,
        'disk' => 'local',
        'path' => $token . '.zip',
        'expires_at' => now()->addDay(),
        'max_downloads' => 3,
    ]);
}

function createReferencedTables(string $prefix): int
{
    foreach (['privacy_requests', 'sites'] as $referenced) {
        Schema::dropIfExists($prefix . $referenced);
        Schema::create($prefix . $referenced, function (Blueprint $table): void {
            $table->id();
        });
    }

    // The legacy table's foreign keys target the unprefixed tables, so those need the same row.
    $id = (int) DB::table($prefix . 'privacy_requests')->insertGetId([]);
    DB::table('privacy_requests')->insert(['id' => $id, 'reference' => 'legacy-' . $id, 'type' => 'access', 'status' => 'submitted', 'submitted_at' => now(), 'created_at' => now(), 'updated_at' => now()]);

    return $id;
}

it('moves a base-name table to the prefixed name, keeps its rows and ids, repoints its foreign keys and does nothing the second time', function (): void {
    $requestId = createReferencedTables('cp_');
    config(['capell.database.table_prefix' => 'cp_']);
    createLegacyExportDeliveriesTable();
    seedLegacyExportDelivery('privacy_export_deliveries', $requestId, 'first');
    seedLegacyExportDelivery('privacy_export_deliveries', $requestId, 'second');

    runRenameExportDeliveriesMigration();

    expect(Schema::hasTable('privacy_export_deliveries'))->toBeFalse()
        ->and(Schema::hasTable('cp_privacy_export_deliveries'))->toBeTrue()
        ->and(DB::table('cp_privacy_export_deliveries')->orderBy('id')->pluck('token', 'id')->all())->toBe([1 => 'first', 2 => 'second']);

    // The foreign keys now target the prefixed tables: remove the unprefixed request so only they can satisfy a new row.
    DB::table('privacy_requests')->delete();
    seedLegacyExportDelivery('cp_privacy_export_deliveries', $requestId, 'third');
    expect(DB::table('cp_privacy_export_deliveries')->count())->toBe(3)
        ->and(DB::table('cp_privacy_export_deliveries')->where('token', 'third')->value('id'))->toEqual(3);

    runRenameExportDeliveriesMigration();

    expect(DB::table('cp_privacy_export_deliveries')->count())->toBe(3);
});

it('moves the table to the alias on an aliased install', function (): void {
    config(['capell.database.table_aliases' => ['privacy_export_deliveries' => 'export_links']]);
    $requestId = (int) DB::table('privacy_requests')->insertGetId(['reference' => 'ref-1', 'type' => 'access', 'status' => 'submitted', 'submitted_at' => now(), 'created_at' => now(), 'updated_at' => now()]);
    createLegacyExportDeliveriesTable();
    seedLegacyExportDelivery('privacy_export_deliveries', $requestId, 'first');

    runRenameExportDeliveriesMigration();

    expect(Schema::hasTable('export_links'))->toBeTrue()
        ->and(Schema::hasTable('privacy_export_deliveries'))->toBeFalse()
        ->and(DB::table('export_links')->pluck('token')->all())->toBe(['first']);
});

it('leaves a default install untouched', function (): void {
    $requestId = (int) DB::table('privacy_requests')->insertGetId(['reference' => 'ref-2', 'type' => 'access', 'status' => 'submitted', 'submitted_at' => now(), 'created_at' => now(), 'updated_at' => now()]);
    seedLegacyExportDelivery('privacy_export_deliveries', $requestId, 'first');

    runRenameExportDeliveriesMigration();

    expect(Schema::hasTable('privacy_export_deliveries'))->toBeTrue()
        ->and(DB::table('privacy_export_deliveries')->pluck('token')->all())->toBe(['first']);
});

it('does nothing on a fresh prefixed install that has no base-name table', function (): void {
    createReferencedTables('cp_');
    config(['capell.database.table_prefix' => 'cp_']);
    Schema::dropIfExists('privacy_export_deliveries');

    runRenameExportDeliveriesMigration();

    expect(Schema::hasTable('privacy_export_deliveries'))->toBeFalse()
        ->and(Schema::hasTable('cp_privacy_export_deliveries'))->toBeFalse();
});

it('stops and names both tables when both hold data, leaving every row in place', function (): void {
    $requestId = createReferencedTables('cp_');
    config(['capell.database.table_prefix' => 'cp_']);
    createLegacyExportDeliveriesTable();
    seedLegacyExportDelivery('privacy_export_deliveries', $requestId, 'legacy');
    Schema::dropIfExists('cp_privacy_export_deliveries');
    Schema::create('cp_privacy_export_deliveries', function (Blueprint $table): void {
        $table->id();
        $table->string('token');
    });
    DB::table('cp_privacy_export_deliveries')->insert(['token' => 'current']);

    expect(fn () => runRenameExportDeliveriesMigration())
        ->toThrow(RuntimeException::class, 'both [privacy_export_deliveries] (1 rows) and [cp_privacy_export_deliveries] exist');

    expect(DB::table('privacy_export_deliveries')->count())->toBe(1)
        ->and(DB::table('cp_privacy_export_deliveries')->count())->toBe(1);
});

it('leaves an empty base-name table alone when the resolved table already exists', function (): void {
    createReferencedTables('cp_');
    config(['capell.database.table_prefix' => 'cp_']);
    createLegacyExportDeliveriesTable();
    Schema::dropIfExists('cp_privacy_export_deliveries');
    Schema::create('cp_privacy_export_deliveries', function (Blueprint $table): void {
        $table->id();
    });

    runRenameExportDeliveriesMigration();

    expect(Schema::hasTable('privacy_export_deliveries'))->toBeTrue();
});

it('stops before changing anything when rows refer to a request or site missing from the prefixed tables', function (): void {
    $requestId = createReferencedTables('cp_');
    config(['capell.database.table_prefix' => 'cp_']);
    createLegacyExportDeliveriesTable();
    seedLegacyExportDelivery('privacy_export_deliveries', $requestId, 'valid');
    // Present in the unprefixed parent only, as a row whose real parent was deleted would be.
    DB::table('privacy_requests')->insert(['id' => 99, 'reference' => 'gone', 'type' => 'access', 'status' => 'submitted', 'submitted_at' => now(), 'created_at' => now(), 'updated_at' => now()]);
    seedLegacyExportDelivery('privacy_export_deliveries', 99, 'orphaned');

    expect(fn () => runRenameExportDeliveriesMigration())
        ->toThrow(RuntimeException::class, '1 rows refer to a request missing from [cp_privacy_requests]');

    expect(Schema::hasTable('cp_privacy_export_deliveries'))->toBeFalse()
        ->and(DB::table('privacy_export_deliveries')->orderBy('id')->pluck('token')->all())->toBe(['valid', 'orphaned']);
});

it('removes the half-built table and keeps the rows when the copy fails, so a rerun succeeds', function (): void {
    $requestId = createReferencedTables('cp_');
    config(['capell.database.table_prefix' => 'cp_']);
    createLegacyExportDeliveriesTable(nullableDisk: true);
    seedLegacyExportDelivery('privacy_export_deliveries', $requestId, 'fine');
    DB::table('privacy_export_deliveries')->where('token', 'fine')->update(['disk' => null]);

    expect(fn () => runRenameExportDeliveriesMigration())->toThrow(QueryException::class);

    expect(Schema::hasTable('cp_privacy_export_deliveries'))->toBeFalse()
        ->and(DB::table('privacy_export_deliveries')->pluck('token')->all())->toBe(['fine']);

    DB::table('privacy_export_deliveries')->update(['disk' => 'local']);
    runRenameExportDeliveriesMigration();

    expect(Schema::hasTable('privacy_export_deliveries'))->toBeFalse()
        ->and(DB::table('cp_privacy_export_deliveries')->pluck('token')->all())->toBe(['fine']);
});

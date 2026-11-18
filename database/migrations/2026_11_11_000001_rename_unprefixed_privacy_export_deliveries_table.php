<?php

declare(strict_types=1);

use Capell\Core\Enums\Database\DatabaseFamily;
use Capell\Core\Facades\CapellDatabase;
use Capell\Core\Support\TableName;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\Config;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * The export deliveries migration used to create its table under the configured
 * base name even when the install prefixes or aliases Capell tables. Installs
 * that ran it then hold the table under the base name, while the model now
 * resolves the prefixed or aliased name. Move it once so those installs keep
 * their delivery history.
 *
 * The old table's foreign keys pointed at the unprefixed privacy_requests and
 * sites tables, so a plain rename would keep them dangling. Instead the table
 * is built at the resolved name with the current schema, the rows are copied
 * across with their ids and the old table is dropped.
 *
 * The delivery rows were always read through the model, which resolved its
 * requests and sites to the prefixed or aliased tables, so their ids refer to
 * those tables. A row whose request or site no longer exists there cannot
 * satisfy the new keys. Such rows are neither dropped nor force-fitted: the
 * migration stops before changing anything and names the counts, so an operator
 * decides what to do with them. For the same reason it refuses to continue when
 * both tables hold data. Default and fresh installs never match: the base and
 * resolved names are equal, or the base-name table does not exist.
 */
return new class extends Migration
{
    public function up(): void
    {
        $baseName = Config::string('capell-privacy-center.tables.export_deliveries', 'privacy_export_deliveries');
        $resolved = TableName::resolve($baseName);

        if ($baseName === $resolved || ! Schema::hasTable($baseName)) {
            return;
        }

        if (Schema::hasTable($resolved)) {
            $this->refuseWhenBothTablesHoldData($baseName, $resolved);

            return;
        }

        $this->refuseWhenRowsLackParents($baseName);

        try {
            $create = require __DIR__ . '/2026_11_04_000002_create_privacy_export_deliveries_table.php';
            $create->up();

            $copyable = array_values(array_intersect(Schema::getColumnListing($baseName), Schema::getColumnListing($resolved)));

            DB::table($resolved)->insertUsing($copyable, DB::table($baseName)->select($copyable));

            $this->advanceIdSequence($resolved);
        } catch (Throwable $exception) {
            // MySQL commits DDL immediately: remove the half-built table so a rerun starts clean
            // and the rows stay in the old table. On PostgreSQL the surrounding transaction is
            // already aborted and rolls the table back itself, so a failing cleanup must never
            // hide the original error.
            try {
                Schema::dropIfExists($resolved);
            } catch (Throwable) {
            }

            throw $exception;
        }

        Schema::drop($baseName);
    }

    public function down(): void
    {
        // The resolved name is the supported location; renaming back would
        // strand the table where the model no longer looks.
    }

    /** Copying explicit ids does not move a PostgreSQL sequence, so the next insert would collide. */
    private function advanceIdSequence(string $table): void
    {
        if (CapellDatabase::for(DB::connection())->family() !== DatabaseFamily::PostgreSql) {
            return;
        }

        $maxId = DB::table($table)->max('id');

        if (! is_numeric($maxId)) {
            return;
        }

        DB::select("select setval(pg_get_serial_sequence(?, 'id'), ?)", [DB::connection()->getTablePrefix() . $table, (int) $maxId]);
    }

    private function refuseWhenBothTablesHoldData(string $baseName, string $resolved): void
    {
        $legacyRows = DB::table($baseName)->count();

        throw_if($legacyRows > 0, RuntimeException::class, sprintf(
            'Cannot move the privacy export deliveries: both [%s] (%d rows) and [%s] exist. Merge or remove one of them, then run the migration again.',
            $baseName,
            $legacyRows,
            $resolved,
        ));
    }

    private function refuseWhenRowsLackParents(string $baseName): void
    {
        $requests = TableName::resolve(Config::string('capell-privacy-center.tables.privacy_requests', 'privacy_requests'));
        $sites = TableName::resolve('sites');

        foreach ([$requests, $sites] as $parent) {
            throw_unless(Schema::hasTable($parent), RuntimeException::class, sprintf(
                'Cannot move the privacy export deliveries from [%s]: the parent table [%s] does not exist yet. Run the other migrations first.',
                $baseName,
                $parent,
            ));
        }

        $withoutRequest = DB::table($baseName)->whereNotIn('privacy_request_id', DB::table($requests)->select('id'))->count();
        $withoutSite = DB::table($baseName)->whereNotNull('site_id')->whereNotIn('site_id', DB::table($sites)->select('id'))->count();

        throw_if($withoutRequest > 0 || $withoutSite > 0, RuntimeException::class, sprintf(
            'Cannot move the privacy export deliveries from [%s]: %d rows refer to a request missing from [%s] and %d to a site missing from [%s]. Delete or repair those rows, then run the migration again.',
            $baseName,
            $withoutRequest,
            $requests,
            $withoutSite,
            $sites,
        ));
    }
};

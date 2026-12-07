<?php

declare(strict_types=1);

use Capell\Core\Support\TableName;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** Ties each public consent row to the visitor's random consent ID, so one choice can be proven and audited. */
return new class extends Migration
{
    public function up(): void
    {
        $table = $this->tableName();

        if (Schema::hasColumn($table, 'consent_id')) {
            return;
        }

        Schema::table($table, function (Blueprint $blueprint): void {
            $blueprint->uuid('consent_id')->nullable()->after('policy_version');
            $blueprint->index(['consent_id', 'decided_at'], $this->indexName());
        });
    }

    public function down(): void
    {
        $table = $this->tableName();

        if (! Schema::hasColumn($table, 'consent_id')) {
            return;
        }

        Schema::table($table, function (Blueprint $blueprint): void {
            $blueprint->dropIndex($this->indexName());
            $blueprint->dropColumn('consent_id');
        });
    }

    /** The physical table, with the configured Capell table prefix or alias, as the create migration names it. */
    private function tableName(): string
    {
        return TableName::resolve($this->baseTableName());
    }

    private function indexName(): string
    {
        return TableName::namedIndex($this->baseTableName(), 'privacy_consent_records_consent_idx');
    }

    private function baseTableName(): string
    {
        $table = config('capell-privacy-center.tables.consent_records', 'privacy_consent_records');

        return is_string($table) && $table !== '' ? $table : 'privacy_consent_records';
    }
};

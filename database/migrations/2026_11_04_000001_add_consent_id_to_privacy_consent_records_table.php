<?php

declare(strict_types=1);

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
            $blueprint->index(['consent_id', 'decided_at'], 'privacy_consent_records_consent_idx');
        });
    }

    public function down(): void
    {
        $table = $this->tableName();

        if (! Schema::hasColumn($table, 'consent_id')) {
            return;
        }

        Schema::table($table, function (Blueprint $blueprint): void {
            $blueprint->dropIndex('privacy_consent_records_consent_idx');
            $blueprint->dropColumn('consent_id');
        });
    }

    private function tableName(): string
    {
        $table = config('capell-privacy-center.tables.consent_records', 'privacy_consent_records');

        return is_string($table) && $table !== '' ? $table : 'privacy_consent_records';
    }
};

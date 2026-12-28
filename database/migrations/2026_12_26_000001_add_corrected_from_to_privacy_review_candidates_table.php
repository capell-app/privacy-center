<?php

declare(strict_types=1);

use Capell\Core\Support\TableName;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/* Keeps the decision a reviewer corrected beside the one that replaced it, so the correction stays on record. */
return new class extends Migration
{
    public function up(): void
    {
        $tableName = $this->tableName();

        if (! Schema::hasTable($tableName) || Schema::hasColumn($tableName, 'corrected_from')) {
            return;
        }

        Schema::table($tableName, function (Blueprint $table): void {
            $table->json('corrected_from')->nullable();
        });
    }

    public function down(): void
    {
        $tableName = $this->tableName();

        if (! Schema::hasTable($tableName) || ! Schema::hasColumn($tableName, 'corrected_from')) {
            return;
        }

        Schema::table($tableName, function (Blueprint $table): void {
            $table->dropColumn('corrected_from');
        });
    }

    private function tableName(): string
    {
        $configured = config('capell-privacy-center.tables.review_candidates');

        return TableName::resolve(is_string($configured) && $configured !== '' ? $configured : 'privacy_review_candidates');
    }
};

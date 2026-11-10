<?php

declare(strict_types=1);

use Capell\Core\Support\TableName;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        $tableName = $this->tableName();

        if (! Schema::hasTable($tableName) || Schema::hasColumn($tableName, 'verification_method')) {
            return;
        }

        Schema::table($tableName, function (Blueprint $table): void {
            $table->nullableMorphs('verified_by', TableName::namedIndex($this->baseTableName('capell-privacy-center.tables.privacy_requests', 'privacy_requests'), 'privacy_requests_verified_by_idx'));
            $table->string('verification_method', 32)->nullable();
            $table->text('verification_evidence')->nullable();
        });
    }

    public function down(): void
    {
        $tableName = $this->tableName();

        if (! Schema::hasTable($tableName) || ! Schema::hasColumn($tableName, 'verification_method')) {
            return;
        }

        Schema::table($tableName, function (Blueprint $table): void {
            $table->dropMorphs('verified_by', TableName::namedIndex($this->baseTableName('capell-privacy-center.tables.privacy_requests', 'privacy_requests'), 'privacy_requests_verified_by_idx'));
            $table->dropColumn(['verification_method', 'verification_evidence']);
        });
    }

    private function baseTableName(string $key, string $fallback): string
    {
        $name = config($key);

        return is_string($name) && $name !== '' ? $name : $fallback;
    }

    private function tableName(): string
    {
        $configured = config('capell-privacy-center.tables.privacy_requests');

        return TableName::resolve(is_string($configured) && $configured !== '' ? $configured : 'privacy_requests');
    }
};

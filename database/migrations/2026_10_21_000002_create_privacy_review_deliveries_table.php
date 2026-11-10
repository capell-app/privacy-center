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
        if (TableName::externalExistsAndIsOwned($tableName, basename(__FILE__, '.php'))) {
            return;
        }

        $candidates = config('capell-privacy-center.tables.review_candidates');
        Schema::create($tableName, function (Blueprint $table) use ($candidates): void {
            $table->id();
            $table->foreignId('candidate_id')->constrained(TableName::resolve(is_string($candidates) && $candidates !== '' ? $candidates : 'privacy_review_candidates'))->cascadeOnDelete();
            $table->unsignedBigInteger('privacy_request_id');
            $table->string('request_reference');
            $table->morphs('subject', TableName::namedIndex($this->baseTableName('capell-privacy-center.tables.review_deliveries', 'privacy_review_deliveries'), 'privacy_review_deliveries_subject_idx'));
            $table->string('operation');
            $table->morphs('resolver', TableName::namedIndex($this->baseTableName('capell-privacy-center.tables.review_deliveries', 'privacy_review_deliveries'), 'privacy_review_deliveries_resolver_idx'));
            $table->string('case_reference', 500);
            $table->dateTime('delivered_at');
            $table->dateTime('consumed_at')->nullable();
            $table->index(['candidate_id', 'privacy_request_id', 'consumed_at'], TableName::namedIndex($this->baseTableName('capell-privacy-center.tables.review_deliveries', 'privacy_review_deliveries'), 'privacy_review_deliveries_request_idx'));
        });
        // Historical `delivered` candidates never stored their original request ID.
        // Preserve their audit in place, with no inferred request/delivery credit.
    }

    public function down(): void
    {
        Schema::dropIfExists($this->tableName());
    }

    private function baseTableName(string $key, string $fallback): string
    {
        $name = config($key);

        return is_string($name) && $name !== '' ? $name : $fallback;
    }

    private function tableName(): string
    {
        $configured = config('capell-privacy-center.tables.review_deliveries');

        return TableName::resolve(is_string($configured) && $configured !== '' ? $configured : 'privacy_review_deliveries');
    }
};

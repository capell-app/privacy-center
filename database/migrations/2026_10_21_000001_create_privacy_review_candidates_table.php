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

        Schema::create($tableName, function (Blueprint $table): void {
            $table->id();
            $table->foreignId('site_id')->nullable()->constrained(TableName::resolve('sites'))->nullOnDelete();
            $table->nullableMorphs('subject', TableName::namedIndex($this->baseTableName('capell-privacy-center.tables.review_candidates', 'privacy_review_candidates'), 'privacy_review_candidates_subject_idx'));
            $table->string('contributor', 64);
            $table->string('candidate_type');
            $table->unsignedBigInteger('candidate_id');
            $table->string('reason', 32);
            $table->dateTime('detected_at');
            $table->dateTime('last_seen_at');
            $table->string('resolution', 32)->nullable();
            $table->dateTime('resolved_at')->nullable();
            $table->nullableMorphs('resolver', TableName::namedIndex($this->baseTableName('capell-privacy-center.tables.review_candidates', 'privacy_review_candidates'), 'privacy_review_candidates_resolver_idx'));
            $table->string('resolved_via', 32)->nullable();
            $table->string('resolution_note', 500)->nullable();
            $table->timestamps();

            $table->unique(['subject_type', 'subject_id', 'contributor', 'candidate_type', 'candidate_id'], TableName::namedIndex($this->baseTableName('capell-privacy-center.tables.review_candidates', 'privacy_review_candidates'), 'privacy_review_candidates_scope_unique'));
            $table->index(['subject_type', 'subject_id', 'resolved_at'], TableName::namedIndex($this->baseTableName('capell-privacy-center.tables.review_candidates', 'privacy_review_candidates'), 'privacy_review_candidates_subject_resolved_idx'));
        });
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
        $configured = config('capell-privacy-center.tables.review_candidates');

        return TableName::resolve(is_string($configured) && $configured !== '' ? $configured : 'privacy_review_candidates');
    }
};

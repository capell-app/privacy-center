<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        $tableName = $this->tableName();

        if (Schema::hasTable($tableName)) {
            return;
        }

        Schema::create($tableName, function (Blueprint $table): void {
            $table->id();
            $table->foreignId('site_id')->nullable()->constrained('sites')->nullOnDelete();
            $table->nullableMorphs('subject', 'privacy_review_candidates_subject_idx');
            $table->string('contributor', 64);
            $table->string('candidate_type');
            $table->unsignedBigInteger('candidate_id');
            $table->string('reason', 32);
            $table->dateTime('detected_at');
            $table->dateTime('last_seen_at');
            $table->string('resolution', 32)->nullable();
            $table->dateTime('resolved_at')->nullable();
            $table->nullableMorphs('resolver', 'privacy_review_candidates_resolver_idx');
            $table->string('resolved_via', 32)->nullable();
            $table->string('resolution_note', 500)->nullable();
            $table->timestamps();

            $table->unique(['subject_type', 'subject_id', 'contributor', 'candidate_type', 'candidate_id'], 'privacy_review_candidates_scope_unique');
            $table->index(['subject_type', 'subject_id', 'resolved_at'], 'privacy_review_candidates_subject_resolved_idx');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists($this->tableName());
    }

    private function tableName(): string
    {
        $configured = config('capell-privacy-center.tables.review_candidates');

        return is_string($configured) && $configured !== '' ? $configured : 'privacy_review_candidates';
    }
};

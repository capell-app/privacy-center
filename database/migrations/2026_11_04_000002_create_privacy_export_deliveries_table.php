<?php

declare(strict_types=1);

use Capell\Core\Support\TableName;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Config;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        $tableName = $this->tableName();
        if (Schema::hasTable($tableName)) {
            return;
        }

        $baseName = Config::string('capell-privacy-center.tables.export_deliveries', 'privacy_export_deliveries');
        $requests = config('capell-privacy-center.tables.privacy_requests');
        $requestsTable = TableName::resolve(is_string($requests) && $requests !== '' ? $requests : 'privacy_requests');

        Schema::create($tableName, function (Blueprint $table) use ($requestsTable, $baseName): void {
            $table->id();
            $table->ulid('token')->unique();
            $table->foreignId('privacy_request_id')->constrained($requestsTable)->cascadeOnDelete();
            $table->foreignId('site_id')->nullable()->constrained(TableName::resolve('sites'))->cascadeOnDelete();
            $table->nullableMorphs('created_by', TableName::namedIndex($baseName, 'privacy_export_deliveries_creator_idx'));
            $table->string('disk');
            $table->string('path');
            $table->dateTime('expires_at')->index();
            $table->unsignedInteger('max_downloads');
            $table->unsignedInteger('download_count')->default(0);
            $table->dateTime('first_downloaded_at')->nullable();
            $table->dateTime('last_downloaded_at')->nullable();
            $table->string('last_download_ip_hash', 64)->nullable();
            $table->dateTime('revoked_at')->nullable();
            $table->dateTime('purged_at')->nullable()->index();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists($this->tableName());
    }

    private function tableName(): string
    {
        $configured = config('capell-privacy-center.tables.export_deliveries');

        return TableName::resolve(is_string($configured) && $configured !== '' ? $configured : 'privacy_export_deliveries');
    }
};

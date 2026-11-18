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

        if (! Schema::hasTable($tableName) || Schema::hasColumn($tableName, 'requester_email')) {
            return;
        }

        Schema::table($tableName, function (Blueprint $table): void {
            // Encrypted by the model: the address a confirmed request must be answered at.
            $table->text('requester_email')->nullable();
        });
    }

    public function down(): void
    {
        $tableName = $this->tableName();

        if (! Schema::hasTable($tableName) || ! Schema::hasColumn($tableName, 'requester_email')) {
            return;
        }

        Schema::table($tableName, function (Blueprint $table): void {
            $table->dropColumn('requester_email');
        });
    }

    private function tableName(): string
    {
        $configured = config('capell-privacy-center.tables.privacy_requests');

        return TableName::resolve(is_string($configured) && $configured !== '' ? $configured : 'privacy_requests');
    }
};

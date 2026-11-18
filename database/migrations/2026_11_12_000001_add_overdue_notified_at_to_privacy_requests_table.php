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

        if (! Schema::hasTable($tableName) || Schema::hasColumn($tableName, 'overdue_notified_at')) {
            return;
        }

        Schema::table($tableName, function (Blueprint $table): void {
            $table->dateTime('overdue_notified_at')->nullable();
        });
    }

    public function down(): void
    {
        $tableName = $this->tableName();

        if (! Schema::hasTable($tableName) || ! Schema::hasColumn($tableName, 'overdue_notified_at')) {
            return;
        }

        Schema::table($tableName, function (Blueprint $table): void {
            $table->dropColumn('overdue_notified_at');
        });
    }

    private function tableName(): string
    {
        $configured = config('capell-privacy-center.tables.privacy_requests');

        return TableName::resolve(is_string($configured) && $configured !== '' ? $configured : 'privacy_requests');
    }
};

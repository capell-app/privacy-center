<?php

declare(strict_types=1);

namespace Capell\PrivacyCenter\Tests;

use Aimeos\Nestedset\NestedSetServiceProvider;
use Capell\Core\Facades\CapellCore;
use Capell\Core\Macros\BlueprintMacros;
use Capell\Core\Support\CapellCoreManager;
use Capell\PrivacyCenter\Providers\PrivacyCenterServiceProvider;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Config;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Lorisleiva\Actions\ActionServiceProvider;
use Orchestra\Testbench\TestCase as OrchestraTestCase;
use Override;
use Spatie\LaravelData\LaravelDataServiceProvider;

require_once __DIR__ . '/autoload.php';

class PrivacyCenterTestCase extends OrchestraTestCase
{
    use RefreshDatabase;

    protected function createPrivacyCenterSite(): int
    {
        return (int) DB::table('sites')->insertGetId([]);
    }

    /**
     * @return class-string[]
     */
    #[Override]
    protected function getPackageProviders(mixed $app): array
    {
        return [
            NestedSetServiceProvider::class,
            ActionServiceProvider::class,
            LaravelDataServiceProvider::class,
            PrivacyCenterServiceProvider::class,
        ];
    }

    #[Override]
    protected function defineEnvironment(mixed $app): void
    {
        /** @var array<string, mixed> $permissionConfig */
        $permissionConfig = require dirname(__DIR__, 3) . '/vendor/spatie/laravel-permission/config/permission.php';

        $app->singleton(CapellCoreManager::class);

        Config::set('database.default', 'sqlite');
        Config::set('database.connections.sqlite.database', ':memory:');
        Config::set('database.connections.sqlite.url');
        Config::set('app.key', 'base64:' . base64_encode(str_repeat('p', 32)));
        Config::set('capell-privacy-center.hash_secret', 'privacy-center-test-secret');
        Config::set('permission', $permissionConfig);
        Blueprint::mixin(new BlueprintMacros);

        CapellCore::forcePackageInstalled(PrivacyCenterServiceProvider::$packageName);
    }

    protected function defineDatabaseMigrations(): void
    {
        Schema::create('privacy_center_test_subjects', function (Blueprint $table): void {
            $table->id();
            $table->string('name');
            $table->timestamps();
        });

        Schema::create('privacy_center_test_consent_sources', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('visit_id')->nullable()->constrained('privacy_center_test_subjects')->nullOnDelete();
            $table->timestamps();
        });

        $this->loadMigrationsFrom(__DIR__ . '/../database/migrations');
    }
}

<?php

declare(strict_types=1);

namespace Capell\PrivacyCenter\Tests;

use Aimeos\Nestedset\NestedSetServiceProvider;
use Capell\Admin\Providers\AdminServiceProvider;
use Capell\Core\Facades\CapellCore;
use Capell\Core\Macros\BlueprintMacros;
use Capell\Core\Providers\CapellServiceProvider;
use Capell\Core\Support\CapellCoreManager;
use Capell\PrivacyCenter\Providers\AdminServiceProvider as PrivacyCenterAdminServiceProvider;
use Capell\PrivacyCenter\Providers\PrivacyCenterServiceProvider;
use Capell\PrivacyCenter\Tests\Fixtures\PrivacyCenterTestSubject;
use Capell\Tests\Support\Concerns\IsolatesTestbenchPaths;
use Capell\Tests\Support\Concerns\RecordsInstalledPackageLifecycles;
use Filament\FilamentServiceProvider;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\Relation;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Config;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;
use Illuminate\Testing\PendingCommand;
use Livewire\LivewireServiceProvider;
use Lorisleiva\Actions\ActionServiceProvider;
use Orchestra\Testbench\TestCase as OrchestraTestCase;
use Override;
use RuntimeException;
use Spatie\LaravelData\LaravelDataServiceProvider;

require_once __DIR__ . '/autoload.php';

class PrivacyCenterTestCase extends OrchestraTestCase
{
    use IsolatesTestbenchPaths;
    use RecordsInstalledPackageLifecycles;
    use RefreshDatabase;

    /** @var array<string, class-string<Model>>|null */
    private ?array $morphMapBeforeTest = null;

    #[Override]
    protected function setUp(): void
    {
        parent::setUp();
        // Core requires every morph target to be in the morph map, and the test
        // subject is a fixture rather than a registered Capell model. Privacy
        // subjects are stored by class name, so map the class to itself.
        $this->morphMapBeforeTest = Relation::morphMap();
        Relation::morphMap([PrivacyCenterTestSubject::class => PrivacyCenterTestSubject::class]);
    }

    #[Override]
    protected function tearDown(): void
    {
        if ($this->morphMapBeforeTest !== null) {
            Relation::morphMap($this->morphMapBeforeTest, merge: false);
            $this->morphMapBeforeTest = null;
        }

        parent::tearDown();
    }

    /** @param array<string, mixed> $parameters */
    protected function runPrivacyReviewCommand(string $command, array $parameters = []): PendingCommand
    {
        $pending = $this->artisan($command, $parameters);
        if (! $pending instanceof PendingCommand) {
            throw new RuntimeException('Expected an interactive test command.');
        }

        return $pending;
    }

    protected function createPrivacyCenterSite(): int
    {
        DB::statement('CREATE TABLE IF NOT EXISTS "users" ("id" integer primary key autoincrement not null, "created_at" datetime, "updated_at" datetime)');

        $attributes = [];
        $siteColumns = $this->tableColumns('sites');

        if (in_array('uuid', $siteColumns, true)) {
            $attributes['uuid'] = (string) Str::uuid();
        }

        if (in_array('name', $siteColumns, true)) {
            $attributes['name'] = 'Privacy Center Test Site';
        }

        if (in_array('blueprint_id', $siteColumns, true)) {
            $attributes['blueprint_id'] = $this->createPrivacyCenterBlueprint('Site', 'privacy-center-test-site', 'site');
        }

        if (in_array('language_id', $siteColumns, true)) {
            $attributes['language_id'] = $this->createPrivacyCenterLanguage();
        }

        if (in_array('theme_id', $siteColumns, true)) {
            $attributes['theme_id'] = $this->createPrivacyCenterTheme();
        }

        return (int) DB::table('sites')->insertGetId($attributes);
    }

    /**
     * @return class-string[]
     */
    #[Override]
    protected function getPackageProviders(mixed $app): array
    {
        return [
            CapellServiceProvider::class,
            NestedSetServiceProvider::class,
            ActionServiceProvider::class,
            LaravelDataServiceProvider::class,
            LivewireServiceProvider::class,
            FilamentServiceProvider::class,
            AdminServiceProvider::class,
            PrivacyCenterServiceProvider::class,
            PrivacyCenterAdminServiceProvider::class,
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
        CapellCore::forcePackageInstalled(AdminServiceProvider::$packageName);
    }

    #[Override]
    protected function defineDatabaseMigrations(): void
    {
        Schema::create('users', function (Blueprint $table): void {
            $table->id();
            $table->timestamps();
        });

        $this->loadMigrationsFrom(dirname(__DIR__, 3) . '/vendor/capell-app/core/database/migrations');

        Schema::create('privacy_center_test_subjects', function (Blueprint $table): void {
            $table->id();
            $table->string('name');
            $table->string('email')->nullable();
            $table->timestamps();
            $table->softDeletes();
        });

        Schema::create('privacy_center_test_consent_sources', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('visit_id')->nullable()->constrained('privacy_center_test_subjects')->nullOnDelete();
            $table->timestamps();
        });

        $this->loadMigrationsFrom(__DIR__ . '/../database/migrations');
    }

    private function createPrivacyCenterTheme(): int
    {
        if (! Schema::hasTable('themes')) {
            return 1;
        }

        $themeValue = DB::table('themes')->where('key', 'privacy-center-test-theme')->value('id');
        $themeId = is_int($themeValue) ? $themeValue : 0;

        if ($themeId > 0) {
            return $themeId;
        }

        return (int) DB::table('themes')->insertGetId([
            'name' => 'Privacy Center Test Theme',
            'key' => 'privacy-center-test-theme',
            'blueprint_id' => $this->createPrivacyCenterBlueprint('Theme', 'privacy-center-test-theme', 'theme'),
            'created_at' => now(),
            'updated_at' => now(),
        ]);
    }

    private function createPrivacyCenterLanguage(): int
    {
        if (! Schema::hasTable('languages')) {
            return 1;
        }

        $languageValue = DB::table('languages')->where('code', 'en')->value('id');
        $languageId = is_int($languageValue) ? $languageValue : 0;

        if ($languageId > 0) {
            return $languageId;
        }

        return (int) DB::table('languages')->insertGetId([
            'name' => 'English',
            'code' => 'en',
            'created_at' => now(),
            'updated_at' => now(),
        ]);
    }

    private function createPrivacyCenterBlueprint(string $name, string $key, string $type): int
    {
        if (! Schema::hasTable('blueprints')) {
            return 1;
        }

        $blueprintValue = DB::table('blueprints')
            ->where('key', $key)
            ->where('type', $type)
            ->value('id');
        $blueprintId = is_int($blueprintValue) ? $blueprintValue : 0;

        if ($blueprintId > 0) {
            return $blueprintId;
        }

        return (int) DB::table('blueprints')->insertGetId([
            'name' => $name,
            'key' => $key,
            'type' => $type,
            'default' => true,
            'admin' => json_encode(['configurator' => 'Default'], JSON_THROW_ON_ERROR),
            'created_at' => now(),
            'updated_at' => now(),
        ]);
    }

    /**
     * @return list<string>
     */
    private function tableColumns(string $table): array
    {
        return array_values(collect(DB::select('PRAGMA table_info("' . str_replace('"', '""', $table) . '")'))
            ->pluck('name')
            ->filter(fn (mixed $column): bool => is_string($column) && $column !== '')
            ->values()
            ->all());
    }
}

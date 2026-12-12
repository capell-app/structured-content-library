<?php

declare(strict_types=1);

namespace Capell\StructuredContentLibrary\Tests;

use Aimeos\Nestedset\NestedSetServiceProvider;
use BladeUI\Heroicons\BladeHeroiconsServiceProvider;
use BladeUI\Icons\BladeIconsServiceProvider;
use Capell\Admin\Providers\AdminServiceProvider as CapellAdminServiceProvider;
use Capell\Admin\Settings\AdminSettings;
use Capell\Core\Actions\Install\PrepareVendorTableMigrationAction;
use Capell\Core\Facades\CapellCore;
use Capell\Core\Macros\BlueprintMacros;
use Capell\Core\Providers\CapellServiceProvider;
use Capell\Core\Support\CapellCoreManager;
use Capell\StructuredContentLibrary\Providers\StructuredContentLibraryServiceProvider;
use Capell\StructuredContentLibrary\Tests\Fixtures\Filament\StructuredContentTestPanelProvider;
use Capell\StructuredContentLibrary\Tests\Fixtures\StructuredContentGlobalTestUser;
use Capell\Tests\Support\Concerns\IsolatesTestbenchPaths;
use Capell\Tests\Support\Concerns\RecordsInstalledPackageLifecycles;
use Filament\Actions\ActionsServiceProvider;
use Filament\FilamentServiceProvider;
use Filament\Forms\FormsServiceProvider;
use Filament\Infolists\InfolistsServiceProvider;
use Filament\Notifications\NotificationsServiceProvider;
use Filament\Schemas\SchemasServiceProvider;
use Filament\Support\SupportServiceProvider;
use Filament\Tables\TablesServiceProvider;
use Filament\Widgets\WidgetsServiceProvider;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Foundation\Application;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Config;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;
use Livewire\LivewireServiceProvider;
use Lorisleiva\Actions\ActionServiceProvider;
use Orchestra\Testbench\TestCase;
use Override;
use ReflectionClass;
use RuntimeException;
use Spatie\Activitylog\ActivitylogServiceProvider;
use Spatie\LaravelData\LaravelDataServiceProvider;

spl_autoload_register(function (string $class): void {
    $prefix = 'Capell\\StructuredContentLibrary\\';

    if (! str_starts_with($class, $prefix)) {
        return;
    }

    $path = __DIR__ . '/../src/' . str_replace('\\', '/', substr($class, strlen($prefix))) . '.php';

    if (file_exists($path)) {
        require_once $path;
    }
});

class StructuredContentLibraryTestCase extends TestCase
{
    use IsolatesTestbenchPaths;
    use RecordsInstalledPackageLifecycles;
    use RefreshDatabase;

    #[Override]
    protected function setUp(): void
    {
        parent::setUp();

        if (! Schema::hasTable('users')) {
            Schema::create('users', function (Blueprint $table): void {
                $table->id();
            });
        }

        // This harness has no settings store, so the admin settings the list page reads keep their defaults.
        $this->app->instance(AdminSettings::class, new ReflectionClass(AdminSettings::class)->newInstanceWithoutConstructor());

        $this->actingAs(new StructuredContentGlobalTestUser);
    }

    public function createStructuredContentSite(string $name): int
    {
        $timestamp = now();
        $key = str($name)->slug()->append('-', str()->random(8))->toString();
        $blueprintId = (int) DB::table('blueprints')->insertGetId([
            'name' => $name . ' blueprint',
            'type' => 'theme',
            'key' => $key,
            'created_at' => $timestamp,
            'updated_at' => $timestamp,
        ]);
        $themeId = (int) DB::table('themes')->insertGetId([
            'name' => $name . ' theme',
            'blueprint_id' => $blueprintId,
            'key' => $key,
            'created_at' => $timestamp,
            'updated_at' => $timestamp,
        ]);
        $languageId = (int) DB::table('languages')->insertGetId([
            'name' => $name . ' language',
            'code' => substr($key, 0, 8),
            'created_at' => $timestamp,
            'updated_at' => $timestamp,
        ]);

        return (int) DB::table('sites')->insertGetId([
            'uuid' => (string) Str::uuid(),
            'name' => $name,
            'blueprint_id' => $blueprintId,
            'theme_id' => $themeId,
            'language_id' => $languageId,
            'created_at' => $timestamp,
            'updated_at' => $timestamp,
        ]);
    }

    /**
     * @param  Application  $app
     * @return class-string[]
     */
    #[Override]
    protected function getPackageProviders(mixed $app): array
    {
        return [
            // Core may resolve the view factory during registration, so bind icons first.
            BladeIconsServiceProvider::class,
            BladeHeroiconsServiceProvider::class,
            CapellServiceProvider::class,
            ActivitylogServiceProvider::class,
            NestedSetServiceProvider::class,
            ActionServiceProvider::class,
            LaravelDataServiceProvider::class,
            // Register Filament's partial-render hook before Livewire boots its hook registry.
            SupportServiceProvider::class,
            LivewireServiceProvider::class,
            SchemasServiceProvider::class,
            FormsServiceProvider::class,
            ActionsServiceProvider::class,
            TablesServiceProvider::class,
            InfolistsServiceProvider::class,
            NotificationsServiceProvider::class,
            WidgetsServiceProvider::class,
            FilamentServiceProvider::class,
            StructuredContentTestPanelProvider::class,
            CapellAdminServiceProvider::class,
            StructuredContentLibraryServiceProvider::class,
        ];
    }

    /**
     * @param  Application  $app
     */
    #[Override]
    protected function defineEnvironment(mixed $app): void
    {
        /** @var array<string, mixed> $permissionConfig */
        $permissionConfig = require dirname(__DIR__, 3) . '/vendor/spatie/laravel-permission/config/permission.php';

        $app->singleton(CapellCoreManager::class);

        Config::set('database.default', 'sqlite');
        Config::set('database.connections.sqlite.database', ':memory:');
        Config::set('database.connections.sqlite.url');
        Config::set('app.key', 'base64:' . base64_encode(str_repeat('x', 32)));
        Config::set('permission', $permissionConfig);
        // Translations log their changes; these tests do not need the activity log table.
        Config::set('activitylog.enabled', false);
        Blueprint::mixin(new BlueprintMacros);
        CapellCore::forcePackageInstalled(StructuredContentLibraryServiceProvider::$packageName);
    }

    protected function defineDatabaseMigrations(): void
    {
        $this->loadMigrationsFrom($this->publishedMediaMigrationPath());
        $this->loadMigrationsFrom(dirname(__DIR__, 3) . '/vendor/capell-app/core/database/migrations');
        $this->loadMigrationsFrom(__DIR__ . '/../database/migrations');
    }

    /**
     * An install publishes the media library's table, configured by Core, ahead of Core's media
     * migrations; Core then checks it owns the table by comparing the published file with that
     * stub. Publish it the same way so records can carry pictures in these tests.
     */
    private function publishedMediaMigrationPath(): string
    {
        $directory = sys_get_temp_dir() . '/capell-structured-content-library-vendor-migrations-' . getmypid();
        $stub = dirname(__DIR__, 3) . '/vendor/spatie/laravel-medialibrary/database/migrations/create_media_table.php.stub';
        $contents = file_get_contents($stub);

        throw_unless(is_string($contents), RuntimeException::class, 'The media library migration stub could not be read.');

        if (! is_dir($directory)) {
            mkdir($directory, 0o755, true);
        }

        file_put_contents($directory . '/2026_05_10_190826_create_media_table.php', PrepareVendorTableMigrationAction::run('create_media_table', $contents));

        return $directory;
    }
}

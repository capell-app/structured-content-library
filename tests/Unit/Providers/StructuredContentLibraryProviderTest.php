<?php

declare(strict_types=1);

use Capell\Core\Facades\CapellCore;
use Capell\Core\Support\Manifest\ManifestValidator;
use Capell\Core\Support\Packages\AbstractPackageServiceProvider;
use Capell\Frontend\Data\CacheInvalidationRule;
use Capell\Frontend\Support\Cache\CacheInvalidationRegistry;
use Capell\StructuredContentLibrary\Actions\BuildPublicStructuredContentItemsAction;
use Capell\StructuredContentLibrary\Actions\BuildStructuredContentSectionsAction;
use Capell\StructuredContentLibrary\Actions\InvalidateStructuredContentPublicOutputAction;
use Capell\StructuredContentLibrary\Data\PublicStructuredContentItemData;
use Capell\StructuredContentLibrary\Data\StructuredContentSectionData;
use Capell\StructuredContentLibrary\Enums\StructuredContentType;
use Capell\StructuredContentLibrary\Filament\Resources\StructuredContentItems\StructuredContentItemResource;
use Capell\StructuredContentLibrary\Manifest\StructuredContentItemResourceContribution;
use Capell\StructuredContentLibrary\Manifest\StructuredContentModelsContribution;
use Capell\StructuredContentLibrary\Manifest\StructuredContentSectionAdapterContribution;
use Capell\StructuredContentLibrary\Manifest\StructuredContentThemeAdapterContribution;
use Capell\StructuredContentLibrary\Models\StructuredContentItem;
use Capell\StructuredContentLibrary\Providers\StructuredContentLibraryServiceProvider;
use Capell\StructuredContentLibrary\Tests\StructuredContentLibraryTestCase;
use Capell\Tests\Support\PackageInstallationTestCase;
use Illuminate\Foundation\Application;
use Illuminate\Support\Facades\File;

require_once dirname(__DIR__, 2) . '/StructuredContentLibraryTestCase.php';

uses(StructuredContentLibraryTestCase::class);

it('declares provider classes and package metadata', function (): void {
    $manifest = capell_json_file_array(__DIR__ . '/../../../capell.json');
    $composer = capell_json_file_array(__DIR__ . '/../../../composer.json');

    (new ManifestValidator)->validate($manifest, $composer, 'capell-app/structured-content-library', __DIR__ . '/../../../capell.json');

    expect(StructuredContentLibraryServiceProvider::class)->toExtend(AbstractPackageServiceProvider::class)
        ->and(StructuredContentLibraryServiceProvider::$name)->toBe('capell-structured-content-library')
        ->and(StructuredContentLibraryServiceProvider::$packageName)->toBe('capell-app/structured-content-library')
        ->and($manifest['name'])->toBe('capell-app/structured-content-library')
        ->and(data_get($manifest, 'providers.runtime'))->toBe([StructuredContentLibraryServiceProvider::class])
        ->and(data_get($manifest, 'providers.admin'))->toBe([StructuredContentLibraryServiceProvider::class])
        ->and(data_get($manifest, 'contributes.0.type'))->toBe('admin-resource')
        ->and(data_get($manifest, 'contributes.0.class'))->toBe(StructuredContentItemResourceContribution::class)
        ->and(data_get($manifest, 'contributes.0.resourceClass'))->toBe(StructuredContentItemResource::class)
        ->and(data_get($manifest, 'contributes'))->toContain([
            'type' => 'model',
            'class' => StructuredContentModelsContribution::class,
        ])
        ->and(data_get($manifest, 'contributes'))->toContain([
            'type' => 'agent-capability',
            'class' => StructuredContentSectionAdapterContribution::class,
            'capability' => 'content-section-adapter',
            'adapter' => 'content-sections',
            'actionClass' => BuildStructuredContentSectionsAction::class,
            'outputDataClass' => StructuredContentSectionData::class,
            'consumerPackages' => ['capell-app/layout-builder'],
            'publicOutputSafety' => 'Returns hydrated public DTOs only; no public route, Blade query, editor marker, model id, field path, signed URL, or package identifier is emitted.',
        ])
        ->and(data_get($manifest, 'contributes'))->toContain([
            'type' => 'agent-capability',
            'class' => StructuredContentThemeAdapterContribution::class,
            'capability' => 'theme-adapter',
            'adapter' => 'theme',
            'actionClass' => BuildPublicStructuredContentItemsAction::class,
            'outputDataClass' => PublicStructuredContentItemData::class,
            'consumerPackages' => ['capell-app/theme-foundation'],
            'publicOutputSafety' => 'Returns hydrated public DTOs only; no public route, Blade query, editor marker, model id, field path, signed URL, or package identifier is emitted.',
        ])
        ->and(data_get($manifest, 'contributionTraceability.deferredContributions'))->not->toContain('admin-resource')
        ->and(data_get($manifest, 'contributionTraceability.deferredContributions'))->toBe([])
        ->and(data_get($manifest, 'actions.buildStructuredContentSections'))
        ->toBe(BuildStructuredContentSectionsAction::class)
        ->and(data_get($manifest, 'capabilities'))->toContain(
            'structured-content-library',
        )
        ->and(data_get($manifest, 'capabilities'))->not->toContain('structured-content-section-adapter')
        ->not->toContain('structured-content-theme-adapter')
        ->and($manifest['description'])->toBeString()->not->toBeEmpty();

    assertCapellPackageDescription('structured-content-library', $manifest);
});

it('keeps adapter contribution markers aligned with public data actions', function (): void {
    expect(StructuredContentSectionAdapterContribution::adapterKey())->toBe('content-section-adapter')
        ->and(StructuredContentSectionAdapterContribution::actionClass())->toBe(BuildStructuredContentSectionsAction::class)
        ->and(StructuredContentSectionAdapterContribution::outputDataClass())->toBe(StructuredContentSectionData::class)
        ->and(StructuredContentSectionAdapterContribution::compatibleCapellApiVersion())->toBe('^1.0')
        ->and(StructuredContentThemeAdapterContribution::adapterKey())->toBe('theme-adapter')
        ->and(StructuredContentThemeAdapterContribution::actionClass())->toBe(BuildPublicStructuredContentItemsAction::class)
        ->and(StructuredContentThemeAdapterContribution::outputDataClass())->toBe(PublicStructuredContentItemData::class)
        ->and(StructuredContentThemeAdapterContribution::compatibleCapellApiVersion())->toBe('^1.0');
});

it('declares the marketplace screenshot contract without promoting mock captures', function (): void {
    $manifest = capell_json_file_array(__DIR__ . '/../../../capell.json');
    $contract = capell_json_file_array(__DIR__ . '/../../../docs/screenshots.json');
    $screenshots = data_get($manifest, 'marketplace.screenshots', []);
    $entries = $contract['entries'] ?? [];

    throw_unless(is_array($screenshots), RuntimeException::class, 'Structured Content screenshots must be an array.');
    throw_unless(is_array($entries), RuntimeException::class, 'Structured Content screenshot contract entries must be an array.');

    $manifestPaths = collect($screenshots)
        ->pluck('path')
        ->all();

    expect($manifestPaths)->toBe([
        'docs/screenshots/structured-content-library-close-up.webp',
        'docs/assets/marketplace/listing-structured-content-list.png',
        'docs/assets/marketplace/listing-structured-content-form.png',
        'docs/assets/marketplace/listing-structured-content-theme-rendering.png',
        'docs/assets/marketplace/extension-card.jpg',
    ]);

    $entriesById = collect($entries)->keyBy('id');

    foreach ($manifestPaths as $path) {
        throw_unless(is_string($path), RuntimeException::class, 'Structured Content screenshot paths must be strings.');

        expect(File::exists(__DIR__ . '/../../../' . $path))->toBeTrue();

        // A listing capture is a byte-for-byte copy of an accepted runner capture of a
        // required contract entry; anything else (a mock or a one-off image) is refused.
        if (! str_starts_with(basename($path), 'listing-')) {
            continue;
        }

        $entry = $entriesById->get(substr(basename($path, '.png'), strlen('listing-')));

        throw_unless(is_array($entry), RuntimeException::class, "Listing capture {$path} has no screenshot contract entry.");

        $screenshotPath = $entry['screenshotPath'] ?? null;

        throw_unless(is_string($screenshotPath), RuntimeException::class, "Listing capture {$path} has no accepted capture path.");

        $capture = __DIR__ . '/../../../docs/screenshots/' . basename($screenshotPath);

        expect($entry['required'] ?? false)->toBeTrue()
            ->and($entry)->not->toHaveKey('fixtureKind')
            ->and(File::exists($capture))->toBeTrue()
            ->and(hash_file('sha256', __DIR__ . '/../../../' . $path))->toBe(hash_file('sha256', $capture));
    }

    expect(collect($entries)->pluck('id')->all())->toBe([
        'structured-content-list',
        'structured-content-form',
        'structured-content-theme-rendering',
        'structured-content-testimonial-public',
        'structured-content-type-variation',
        'structured-content-empty-state',
        'structured-content-library-admin-sidebar-menu-open',
        'structured-content-library-close-up',
    ]);
});

it('declares all first-class reusable content concepts', function (): void {
    expect(array_map(
        static fn (StructuredContentType $type): string => $type->value,
        StructuredContentType::cases(),
    ))->toBe([
        'case_study',
        'testimonial',
        'team_member',
        'service',
        'faq',
        'resource',
        'partner',
        'location',
        'logo',
    ]);
});

it('makes structured content models and tables available after installation', function (): void {
    PackageInstallationTestCase::assertInProcessInstallation('structured-content-library', function (Application $app, Closure $refresh): void {
        expect(CapellCore::getModels())->not->toContain(StructuredContentItem::class)
            ->and(CapellCore::getProtectedTables())->not->toContain('structured_content_items');

        $refresh();

        expect(CapellCore::getModels())->toContain(StructuredContentItem::class)
            ->and(CapellCore::getProtectedTables())->toContain('structured_content_items');
    });
});

it('invalidates structured content cache entries after installation', function (): void {
    PackageInstallationTestCase::assertInProcessInstallation('structured-content-library', function (Application $app, Closure $refresh): void {
        $registry = $app->make(CacheInvalidationRegistry::class);
        expect($registry->planForModel(StructuredContentItem::class)->rules)->toBeEmpty();

        $refresh();

        expect($registry->planForModel(StructuredContentItem::class)->rules)
            ->toEqual(array_map(CacheInvalidationRule::invalidatePattern(...), InvalidateStructuredContentPublicOutputAction::PAGE_CACHE_PATTERNS));
    });
});

it('keeps cache invalidation plans stable across repeated runtime refreshes', function (): void {
    PackageInstallationTestCase::assertInProcessInstallation('structured-content-library', function (Application $app, Closure $refresh): void {
        $refresh();
        $registry = $app->make(CacheInvalidationRegistry::class);
        $plan = $registry->planForModel(StructuredContentItem::class);
        expect($plan->rules)->toEqual(array_map(CacheInvalidationRule::invalidatePattern(...), InvalidateStructuredContentPublicOutputAction::PAGE_CACHE_PATTERNS));

        $refresh();

        expect($registry->planForModel(StructuredContentItem::class))->toEqual($plan);
    });
});

it('ships a configurable public cache lifetime', function (): void {
    expect(config('capell-structured-content-library.public_cache_ttl_seconds'))->toBe(300);
});

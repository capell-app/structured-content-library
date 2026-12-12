<?php

declare(strict_types=1);

use Capell\Admin\Filament\ListKit\Widgets\ListKitStatsWidget;
use Capell\StructuredContentLibrary\Enums\StructuredContentStatus;
use Capell\StructuredContentLibrary\Filament\Resources\StructuredContentItems\Pages\ListStructuredContentItems;
use Capell\StructuredContentLibrary\Filament\Resources\StructuredContentItems\StructuredContentItemResource;
use Capell\StructuredContentLibrary\Models\StructuredContentItem;
use Capell\StructuredContentLibrary\Tests\StructuredContentLibraryTestCase;
use Filament\Facades\Filament;
use Illuminate\Support\Facades\Cache;
use Livewire\Livewire;

require_once dirname(__DIR__) . '/StructuredContentLibraryTestCase.php';

uses(StructuredContentLibraryTestCase::class);

beforeEach(function (): void {
    Filament::setCurrentPanel(Filament::getPanel('scl-test'));
    Filament::bootCurrentPanel();
    Cache::flush();
    Livewire::withoutLazyLoading();
});

/**
 * The tiles as a person sees them: label => [count, link].
 *
 * @return array<string, array{count: string, url: string}>
 */
function structuredContentListKitTiles(): array
{
    $html = Livewire::test(ListKitStatsWidget::class, ['resource' => StructuredContentItemResource::class])->html();

    preg_match_all(
        '/<(?:a|div)\b([^>]*)>\s*<div class="fi-wi-stats-overview-stat-content">.*?fi-wi-stats-overview-stat-label">\s*(.*?)\s*<.*?fi-wi-stats-overview-stat-value">\s*(.*?)\s*</s',
        $html,
        $matches,
        PREG_SET_ORDER,
    );

    $tiles = [];

    foreach ($matches as $match) {
        preg_match('/href="([^"]*)"/', $match[1], $href);
        $tiles[html_entity_decode($match[2])] = ['count' => html_entity_decode($match[3]), 'url' => html_entity_decode($href[1] ?? '')];
    }

    return $tiles;
}

/** @return array{published: StructuredContentItem, draft: StructuredContentItem, archived: StructuredContentItem} */
function structuredContentListKitFixtures(): array
{
    $items = [
        'published' => StructuredContentItem::factory()->published()->create(),
        'draft' => StructuredContentItem::factory()->create(['status' => StructuredContentStatus::Draft]),
        'archived' => StructuredContentItem::factory()->create(['status' => StructuredContentStatus::Archived]),
    ];

    StructuredContentItem::factory()->published()->create();
    StructuredContentItem::factory()->published()->create()->delete();

    return $items;
}

it('counts published and draft items on the tiles, leaving out archived and deleted items', function (): void {
    structuredContentListKitFixtures();

    expect(array_map(static fn (array $tile): string => $tile['count'], structuredContentListKitTiles()))->toBe([
        __('capell-structured-content-library::admin.all_items') => '4',
        StructuredContentStatus::Published->getLabel() => '2',
        StructuredContentStatus::Draft->getLabel() => '1',
    ]);
});

it('lists only draft items when the draft tile is followed', function (): void {
    $items = structuredContentListKitFixtures();

    parse_str((string) parse_url(structuredContentListKitTiles()[StructuredContentStatus::Draft->getLabel()]['url'] ?? '', PHP_URL_QUERY), $query);

    expect($query)->toBe(['filters' => ['status' => ['value' => 'draft']]]);

    Livewire::withQueryParams($query)
        ->test(ListStructuredContentItems::class)
        ->assertCanSeeTableRecords([$items['draft']])
        ->assertCanNotSeeTableRecords([$items['published'], $items['archived']]);
});

it('renders the tiles, collapsed filters and the create action on the list', function (): void {
    Livewire::test(ListStructuredContentItems::class)
        ->assertSuccessful()
        ->assertSeeLivewire(ListKitStatsWidget::class) // @phpstan-ignore method.notFound
        ->assertSeeHtml('x-show="areFiltersOpen"')
        ->assertSeeText(__('capell-structured-content-library::admin.create_action'));
});

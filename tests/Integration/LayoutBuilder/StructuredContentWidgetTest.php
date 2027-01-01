<?php

declare(strict_types=1);

use Capell\Core\Models\Page;
use Capell\Core\Models\Site;
use Capell\LayoutBuilder\Filament\Resources\Widgets\Pages\EditWidget;
use Capell\LayoutBuilder\Models\Widget;
use Capell\LayoutBuilder\Support\CapellLayoutManager;
use Capell\StructuredContentLibrary\Bridges\LayoutBuilder\PlaceStructuredContentOnPageAction;
use Capell\StructuredContentLibrary\Bridges\LayoutBuilder\StructuredContentWidgetItems;
use Capell\StructuredContentLibrary\Data\StructuredContentPayloadData;
use Capell\StructuredContentLibrary\Enums\StructuredContentStatus;
use Capell\StructuredContentLibrary\Enums\StructuredContentType;
use Capell\StructuredContentLibrary\Filament\Resources\StructuredContentItems\Pages\ListStructuredContentItems;
use Capell\StructuredContentLibrary\Models\StructuredContentItem;
use Capell\StructuredContentLibrary\Tests\StructuredContentWithLayoutBuilderTestCase;
use Capell\Tests\Support\Concerns\CreatesAdminUser;
use Filament\Facades\Filament;
use Illuminate\Database\Schema\Blueprint as TableBlueprint;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Schema;

use function Pest\Laravel\get;
use function Pest\Livewire\livewire;

use Spatie\Permission\Models\Permission;

require_once dirname(__DIR__, 5) . '/tests/Packages/Support/ThemeLayoutNativeSupport.php';

uses(StructuredContentWithLayoutBuilderTestCase::class, CreatesAdminUser::class);

beforeEach(function (): void {
    // A new Laravel site caches in the database, where each look in the cache is a query, and a query in a view ends the page.
    foreach (['cache' => 'value', 'cache_locks' => 'owner'] as $name => $holds) {
        Schema::dropIfExists($name);
        Schema::create($name, static function (TableBlueprint $table) use ($holds): void {
            $table->string('key')->primary();
            $table->mediumText($holds);
            $table->bigInteger('expiration')->index();
        });
    }

    config([
        'cache.default' => 'database',
        'capell-frontend.public_view_query_guard.enabled' => true,
        'capell-frontend.public_view_query_guard.mode' => 'exception',
    ]);
    Cache::clearResolvedInstance('cache');
    app()->forgetInstance('cache');
    app()->forgetInstance('cache.store');
});

/** @return array{string, Page} the address of a page with nothing but its own content on it, and the page */
function pageForReusableContent(): array
{
    [$pageUrl] = layoutNativeThemeCreatePage('default', 'Reusable content');
    $page = Page::query()->where('meta->theme_demo->surface', 'homepage')->firstOrFail();
    $layout = $page->layout ?? throw new LogicException('Expected a layout.');
    $layout->forceFill(['containers' => ['main' => ['meta' => ['colspan' => 12], 'widgets' => [['widget_key' => 'page-content', 'occurrence' => 1]]]]])->save();
    CapellLayoutManager::clearContainerWidgets();

    return [(string) $pageUrl->full_url, $page];
}

/** @param array<string, mixed> $attributes */
function publishedContent(StructuredContentType $type, array $attributes): StructuredContentItem
{
    $payload = $attributes['payload'] ?? [];

    return StructuredContentItem::factory()->published()->type($type)->create([
        'summary' => null,
        'content' => null,
        ...$attributes,
        'payload' => StructuredContentPayloadData::from(is_array($payload) ? $payload : []),
    ]);
}

it('shows the items of one kind on the page', function (StructuredContentType $type, array $attributes, array $expected): void {
    [$address, $page] = pageForReusableContent();
    publishedContent($type, $attributes);

    expect(PlaceStructuredContentOnPageAction::run($type, $page))->toBeTrue();
    CapellLayoutManager::clearContainerWidgets();

    $response = get($address)->assertOk();

    foreach ($expected as $words) {
        $response->assertSee($words, false);
    }

    $response->assertDontSee('content_type')->assertDontSee('StructuredContent');
})->with([
    'a question' => [StructuredContentType::Faq, ['title' => 'Opening', 'payload' => ['question' => 'When are you open?', 'answer' => 'Every day.']], ['<summary', 'When are you open?', 'Every day.']],
    'a testimonial' => [StructuredContentType::Testimonial, ['title' => 'Ada', 'payload' => ['quote' => 'A fine club.', 'attribution' => 'Ada Example', 'role' => 'Member', 'company' => 'Example Ltd']], ['<blockquote', 'A fine club.', 'Ada Example', 'Member, Example Ltd']],
    'a team member' => [StructuredContentType::TeamMember, ['title' => 'Grace Example', 'summary' => '<p>Runs the <strong>club</strong>.</p>', 'payload' => ['role' => 'Manager', 'email' => 'grace@example.test', 'phone' => '+44 (0)20 7946 0000']], ['Grace Example', '<strong>club</strong>', 'mailto:grace@example.test', 'tel:+4402079460000']],
    'a location' => [StructuredContentType::Location, ['title' => 'Club house', 'payload' => ['street_address' => '1 Example Street', 'locality' => 'York', 'postal_code' => 'YO1 1AA']], ['<address', '1 Example Street', 'YO1 1AA York']],
    'a partner' => [StructuredContentType::Partner, ['title' => 'Example Ltd', 'payload' => ['url' => 'https://example.test/partner']], ['href="https://example.test/partner"', 'Example Ltd']],
]);

it('shows published items of this site and of all sites only, in their order', function (): void {
    [$address, $page] = pageForReusableContent();
    $service = StructuredContentType::Service;
    publishedContent($service, ['title' => 'Third service', 'sort_order' => 3]);
    publishedContent($service, ['title' => 'Second service', 'sort_order' => 2]);
    publishedContent($service, ['title' => 'First service', 'sort_order' => 1, 'site_id' => $page->site_id]);
    publishedContent($service, ['title' => 'Service of another site', 'site_id' => Site::factory()->create()->id]);
    publishedContent($service, ['title' => 'Draft service', 'status' => StructuredContentStatus::Draft]);
    publishedContent($service, ['title' => 'Planned service', 'published_at' => now()->addDay()]);
    publishedContent(StructuredContentType::Faq, ['title' => 'A question']);

    PlaceStructuredContentOnPageAction::run($service, $page);
    CapellLayoutManager::clearContainerWidgets();

    get($address)->assertOk()
        ->assertSeeInOrder(['First service', 'Second service', 'Third service'])
        ->assertDontSee(['Service of another site', 'Draft service', 'Planned service', 'A question']);
});

it('shows as many items as the widget asks for', function (): void {
    [$address, $page] = pageForReusableContent();

    foreach ([1 => 'First service', 2 => 'Second service', 3 => 'Third service'] as $order => $title) {
        publishedContent(StructuredContentType::Service, ['title' => $title, 'sort_order' => $order]);
    }

    PlaceStructuredContentOnPageAction::run(StructuredContentType::Service, $page);
    $widget = Widget::query()->where('key', 'reusable-content-service')->sole();
    $widget->update(['meta' => [...$widget->meta ?? [], 'limit' => 2]]);
    CapellLayoutManager::clearContainerWidgets();

    get($address)->assertOk()->assertSeeInOrder(['First service', 'Second service'])->assertDontSee('Third service');
});

it('leaves the widget out while there is nothing to show', function (): void {
    [$address, $page] = pageForReusableContent();
    PlaceStructuredContentOnPageAction::run(StructuredContentType::Faq, $page);
    CapellLayoutManager::clearContainerWidgets();

    get($address)->assertOk()->assertDontSee('capell-structured-content')->assertDontSee('widget-reusable-content-faq');
});

it('puts one kind on a page from the list, once', function (): void {
    test()->actingAsAdmin();
    Filament::setCurrentPanel(Filament::getPanel('admin'));
    [$address, $page] = pageForReusableContent();
    publishedContent(StructuredContentType::Faq, ['title' => 'When are you open?']);

    foreach ([1, 2] as $time) {
        livewire(ListStructuredContentItems::class)
            ->callAction('putOnPage', data: ['type' => StructuredContentType::Faq->value, 'page_id' => $page->id])
            ->assertHasNoActionErrors()
            ->assertNotified();
    }

    auth()->logout();
    CapellLayoutManager::clearContainerWidgets();
    $html = (string) get($address)->assertOk()->getContent();

    expect(substr_count($html, 'When are you open?'))->toBe(1)
        ->and(Widget::query()->where('key', 'like', 'reusable-content-%')->count())->toBe(1);
});

it('offers no page to somebody who may not change its layout', function (): void {
    [, $page] = pageForReusableContent();
    $before = $page->layout?->containers;

    foreach (['ViewAny', 'View'] as $ability) {
        Permission::findOrCreate($ability . ':StructuredContentItem', 'web');
    }

    test()->actingAs(test()->createUserWithPermission(['ViewAny:StructuredContentItem', 'View:StructuredContentItem']));
    Filament::setCurrentPanel(Filament::getPanel('admin'));

    livewire(ListStructuredContentItems::class)
        ->callAction('putOnPage', data: ['type' => StructuredContentType::Faq->value, 'page_id' => $page->id]);

    expect($page->refresh()->layout?->containers)->toBe($before)
        ->and(Widget::query()->where('key', 'like', 'reusable-content-%')->exists())->toBeFalse();
});

it('asks which kind the widget shows and how many', function (): void {
    test()->actingAsAdmin();
    Filament::setCurrentPanel(Filament::getPanel('admin'));
    [, $page] = pageForReusableContent();
    PlaceStructuredContentOnPageAction::run(StructuredContentType::Faq, $page);
    $widget = Widget::query()->where('key', 'reusable-content-faq')->sole();

    livewire(EditWidget::class, ['record' => $widget->getKey()])
        ->assertFormFieldExists('meta.content_type')
        ->fillForm(['meta.content_type' => null, 'meta.limit' => StructuredContentWidgetItems::MOST + 1])
        ->call('save')
        ->assertHasFormErrors(['meta.content_type', 'meta.limit'])
        ->fillForm(['meta.content_type' => StructuredContentType::Service->value, 'meta.limit' => 3])
        ->call('save')
        ->assertHasNoFormErrors();

    expect($widget->refresh()->getMeta('content_type'))->toBe(StructuredContentType::Service->value)
        ->and($widget->getMeta('limit'))->toEqual(3);
});

<?php

declare(strict_types=1);

namespace Capell\StructuredContentLibrary\Bridges\LayoutBuilder;

use Capell\Core\Models\Site;
use Capell\Frontend\Data\FrontendRenderContextData;
use Capell\Frontend\Data\PublicPageRenderData;
use Capell\Frontend\Support\Render\PublicRenderDataScope;
use Capell\LayoutBuilder\Contracts\PublicLayoutWidgetAvailability;
use Capell\LayoutBuilder\Models\Widget;
use Capell\StructuredContentLibrary\Actions\BuildPublicStructuredContentItemsAction;
use Capell\StructuredContentLibrary\Data\PublicStructuredContentItemData;
use Capell\StructuredContentLibrary\Enums\StructuredContentType;
use Override;
use WeakMap;

/**
 * Reads the items of a reusable content widget before the page is drawn, so that the public view asks the database
 * nothing. A widget without items is left out of the page, wrapper and heading included.
 */
final class StructuredContentWidgetItems implements PublicLayoutWidgetAvailability
{
    /** The most items one widget shows, also when no number was given. */
    public const int MOST = 100;

    /** @var WeakMap<PublicPageRenderData, array<string, list<PublicStructuredContentItemData>>> */
    private WeakMap $prepared;

    public function __construct()
    {
        $this->prepared = new WeakMap;
    }

    #[Override]
    public function available(Widget $widget, FrontendRenderContextData $context): bool
    {
        if ($widget->getMetaComponent() !== StructuredContentLayoutBuilderBridge::COMPONENT) {
            return true;
        }

        return $this->items($widget, $context->site, $context->publicRenderData) !== [];
    }

    /** @return list<PublicStructuredContentItemData> */
    public function items(Widget $widget, ?Site $site, ?PublicPageRenderData $page = null): array
    {
        $type = $widget->getMeta('content_type');
        $type = is_string($type) ? StructuredContentType::tryFrom($type) : null;

        if (! $type instanceof StructuredContentType || ! $site instanceof Site) {
            return [];
        }

        $limit = $widget->getMeta('limit');
        $limit = is_numeric($limit) && (int) $limit > 0 ? min((int) $limit, self::MOST) : self::MOST;
        $page ??= PublicRenderDataScope::current();
        $key = $type->value . ':' . $limit . ':' . $site->id . ':' . app()->getLocale();

        if ($page instanceof PublicPageRenderData && isset($this->prepared[$page][$key])) {
            return $this->prepared[$page][$key];
        }

        $items = BuildPublicStructuredContentItemsAction::run($type, $site->id, $limit);

        if ($page instanceof PublicPageRenderData) {
            $this->prepared[$page] = [...$this->prepared[$page] ?? [], $key => $items];
        }

        return $items;
    }
}

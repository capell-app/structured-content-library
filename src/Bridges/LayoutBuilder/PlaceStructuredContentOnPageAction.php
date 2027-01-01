<?php

declare(strict_types=1);

namespace Capell\StructuredContentLibrary\Bridges\LayoutBuilder;

use Capell\Core\Contracts\Capabilities\LayoutWidgetHost;
use Capell\Core\Data\Capabilities\LayoutWidgetPlacementRequestData;
use Capell\Core\Facades\CapellCore;
use Capell\Core\Models\Blueprint;
use Capell\Core\Models\Page;
use Capell\LayoutBuilder\Enums\LayoutTypeEnum;
use Capell\LayoutBuilder\Enums\WidgetTypeEnum;
use Capell\LayoutBuilder\Models\Widget;
use Capell\LayoutBuilder\Support\Creator\TypeCreator;
use Capell\StructuredContentLibrary\Enums\StructuredContentType;
use Illuminate\Support\Facades\DB;
use Lorisleiva\Actions\Concerns\AsFake;
use Lorisleiva\Actions\Concerns\AsObject;

/**
 * Puts one kind of reusable content on one page as a widget, straight after the page's own content. Placing the same kind
 * again changes nothing. Returns false when the page's layout has nowhere to put a widget.
 *
 * @method static bool run(StructuredContentType $type, Page $page)
 */
final class PlaceStructuredContentOnPageAction
{
    use AsFake;
    use AsObject;

    public function __construct(private readonly LayoutWidgetHost $host) {}

    public function handle(StructuredContentType $type, Page $page): bool
    {
        $request = new LayoutWidgetPlacementRequestData(
            keyPrefix: 'reusable-content-' . str_replace('_', '-', $type->value),
            name: (string) __('capell-structured-content-library::widget.widget_name', ['type' => $type->getLabel()]),
            component: StructuredContentLayoutBuilderBridge::COMPONENT,
            matchKey: 'content_type',
            meta: ['component' => StructuredContentLayoutBuilderBridge::COMPONENT, 'content_type' => $type->value],
            layoutName: (string) __('capell-structured-content-library::widget.page_layout_name', ['page' => $page->name]),
            configurator: StructuredContentWidgetConfigurator::getKey(),
        );

        return DB::transaction(function () use ($request, $page): bool {
            // The host makes Livewire widgets only. It takes one that is there as it is, so this one is made first.
            $this->ensureWidget($request);

            return $this->host->placeWidget($page, $request);
        });
    }

    /** Looks at the same keys in the same order as the host, so that the host finds this widget. */
    private function ensureWidget(LayoutWidgetPlacementRequestData $request): void
    {
        if (! CapellCore::isPackageAvailable('capell-app/layout-builder')) {
            return;
        }

        $key = $request->keyPrefix;

        for ($next = 2; ($existing = Widget::query()->where('key', $key)->first()) instanceof Widget; $next++) {
            if ($existing->status && $existing->getMetaComponent() === $request->component && $existing->getMeta($request->matchKey) === $request->matchValue()) {
                return;
            }

            $key = $request->keyPrefix . '-' . $next;
        }

        $blueprint = Blueprint::query()
            ->where('type', LayoutTypeEnum::Widget->value)
            ->where('key', WidgetTypeEnum::Default->value)
            ->first() ?? (new TypeCreator)->defaultWidgetType();

        $widget = new Widget;
        $widget->fill([
            'key' => $key,
            'name' => $request->name,
            'blueprint_id' => $blueprint->getKey(),
            'component' => $request->component,
            'is_livewire' => false,
            'meta' => $request->meta,
            'admin' => ['configurator' => $request->configurator],
            'status' => true,
        ])->save();
    }
}

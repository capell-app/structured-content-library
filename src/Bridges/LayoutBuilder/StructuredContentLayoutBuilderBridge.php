<?php

declare(strict_types=1);

namespace Capell\StructuredContentLibrary\Bridges\LayoutBuilder;

use Capell\Admin\Data\AdminSurfaceContributionData;
use Capell\Admin\Facades\CapellAdmin;
use Capell\Core\Data\RenderableDefinitionData;
use Capell\Core\Data\VendorAssetData;
use Capell\Core\Facades\CapellCore;
use Capell\Core\Support\Packages\PackageSurfaceRegistrar;
use Capell\Core\Support\Renderables\RenderableRegistry;
use Capell\LayoutBuilder\Contracts\PublicLayoutWidgetAvailability;
use Capell\LayoutBuilder\Enums\ComponentTypeEnum;
use Capell\LayoutBuilder\Enums\ConfiguratorTypeEnum;
use Capell\LayoutBuilder\Enums\WidgetGeneralFieldEnum;
use Capell\LayoutBuilder\Support\Widgets\WidgetPickerCopyRegistry;
use Capell\StructuredContentLibrary\Providers\StructuredContentLibraryServiceProvider;
use Illuminate\Contracts\Foundation\Application;
use Illuminate\Support\Facades\Blade;

/** Registers the reusable content widget with Layout Builder when Layout Builder is available. */
final class StructuredContentLayoutBuilderBridge
{
    public const string COMPONENT = 'capell-structured-content-library::widget.items';

    public static function register(Application $app): void
    {
        if (! CapellCore::isPackageAvailable('capell-app/layout-builder')) {
            return;
        }

        Blade::component(StructuredContentWidget::class, self::COMPONENT);

        $app->make(RenderableRegistry::class)->register(new RenderableDefinitionData(
            key: self::COMPONENT,
            type: 'layout-widget',
            blade: self::COMPONENT,
        ));

        $app->make(PackageSurfaceRegistrar::class)->components(
            ComponentTypeEnum::Widget->name,
            [StructuredContentWidgetConfigurator::getKey() => self::COMPONENT],
        );

        CapellCore::registerVendorAsset(
            VendorAssetData::tailwindSource('resources/views/components/**/*.blade.php', StructuredContentLibraryServiceProvider::$packageName),
        );

        $describe = static function (WidgetPickerCopyRegistry $registry): void {
            $registry->registerLines(self::COMPONENT, static fn (string $field): mixed => trans('capell-structured-content-library::widget.' . $field), 'heroicon-o-rectangle-stack', null, 'automatic');
            $registry->registerDrawn(self::COMPONENT, WidgetGeneralFieldEnum::Words);
        };
        $app->afterResolving(WidgetPickerCopyRegistry::class, $describe);

        if ($app->resolved(WidgetPickerCopyRegistry::class)) {
            $describe($app->make(WidgetPickerCopyRegistry::class));
        }

        CapellAdmin::contributeToAdminSurface(AdminSurfaceContributionData::configurator(
            class: StructuredContentWidgetConfigurator::class,
            group: ConfiguratorTypeEnum::Widget->value,
            name: StructuredContentWidgetConfigurator::getKey(),
        ));

        // One instance per request: what it prepared for a page never outlives the request.
        $app->scoped(StructuredContentWidgetItems::class);
        $app->tag([StructuredContentWidgetItems::class], PublicLayoutWidgetAvailability::TAG);
    }
}

<?php

declare(strict_types=1);

namespace Capell\StructuredContentLibrary\Bridges\LayoutBuilder;

use Capell\LayoutBuilder\Filament\Configurators\Widgets\DefaultWidgetConfigurator;
use Capell\StructuredContentLibrary\Enums\StructuredContentType;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Schemas\Components\Tabs\Tab;
use Override;

/** Lets an editor choose which kind of reusable content a Layout Builder widget lists, and how much of it. */
final class StructuredContentWidgetConfigurator extends DefaultWidgetConfigurator
{
    #[Override]
    protected function detailsTab(): Tab
    {
        return Tab::make('structured_content')
            ->label(__('capell-structured-content-library::widget.tab'))
            ->icon('heroicon-o-rectangle-stack')
            ->schema([
                Select::make('meta.content_type')
                    ->label(__('capell-structured-content-library::widget.type'))
                    ->helperText(__('capell-structured-content-library::widget.type_help'))
                    ->options(StructuredContentType::class)
                    ->required()
                    // Stands beside the page in the visual editor: without a type the widget shows nothing.
                    ->meta('widget-main-choice', true),
                TextInput::make('meta.limit')
                    ->label(__('capell-structured-content-library::widget.limit'))
                    ->helperText(__('capell-structured-content-library::widget.limit_help', ['most' => StructuredContentWidgetItems::MOST]))
                    ->integer()
                    ->minValue(1)
                    ->maxValue(StructuredContentWidgetItems::MOST),
            ]);
    }
}

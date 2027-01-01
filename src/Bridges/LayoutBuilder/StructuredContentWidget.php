<?php

declare(strict_types=1);

namespace Capell\StructuredContentLibrary\Bridges\LayoutBuilder;

use Capell\Core\Facades\CapellCore;
use Capell\Core\Models\Translation;
use Capell\Frontend\Facades\Frontend;
use Capell\LayoutBuilder\Models\Widget;
use Capell\StructuredContentLibrary\Enums\StructuredContentType;
use Illuminate\Contracts\View\View;
use Illuminate\View\Component;
use stdClass;

/** The public view of a reusable content widget. */
final class StructuredContentWidget extends Component
{
    /** @param  array<array-key, mixed>  $container */
    public function __construct(
        public array $container,
        public string $containerKey,
        public stdClass $loop,
        public Widget $widget,
        private readonly StructuredContentWidgetItems $preparedItems,
    ) {}

    public function render(): View|string
    {
        $items = $this->preparedItems->items($this->widget, Frontend::site());

        if ($items === []) {
            return '';
        }

        $translation = $this->widget->translation;
        $translation = $translation instanceof Translation ? $translation : null;

        $title = trim((string) $translation?->title);

        return view('capell-structured-content-library::components.widget.items', [
            'items' => $items,
            'layout' => match ($items[0]->type) {
                StructuredContentType::Faq => 'questions',
                StructuredContentType::Testimonial => 'quotes',
                StructuredContentType::Partner, StructuredContentType::Logo => 'logos',
                default => 'cards',
            },
            'title' => $title,
            'content' => $translation?->content,
            'itemHeading' => $title === '' ? 'h2' : 'h3',
            // Foundation's wrapper draws the background, the spacing and the width chosen for the widget.
            'wrapper' => CapellCore::isPackageAvailable('capell-app/theme-foundation')
                ? 'capell-theme-foundation::widget.wrapper'
                : 'capell-structured-content-library::widget.section',
        ]);
    }
}

<?php

declare(strict_types=1);

namespace Capell\StructuredContentLibrary\Filament\Resources\StructuredContentItems\Actions;

use Capell\Admin\Enums\ResourceEnum;
use Capell\Admin\Support\AdminSurfaceLookup;
use Capell\Admin\Support\Pages\VisitorAccess;
use Capell\Admin\Support\PageUrlPresenter;
use Capell\Core\Actions\ContentLocks\FindConflictingContentLockAction;
use Capell\Core\Contracts\Capabilities\LayoutWidgetHost;
use Capell\Core\Models\ContentLock;
use Capell\Core\Models\Page;
use Capell\StructuredContentLibrary\Bridges\LayoutBuilder\PlaceStructuredContentOnPageAction;
use Capell\StructuredContentLibrary\Bridges\LayoutBuilder\StructuredContentLayoutBuilderBridge;
use Capell\StructuredContentLibrary\Enums\StructuredContentType;
use Capell\StructuredContentLibrary\Support\PagesForStructuredContent;
use Filament\Actions\Action;
use Filament\Facades\Filament;
use Filament\Forms\Components\Select;
use Filament\Notifications\Notification;
use Illuminate\Contracts\Auth\Authenticatable;
use Override;

/** "Show on a page": asks for the kind of content and the page, and puts it there. Offered with Layout Builder only. */
final class PutContentOnPageAction extends Action
{
    #[Override]
    protected function setUp(): void
    {
        parent::setUp();

        $this
            ->label(__('capell-structured-content-library::widget.place'))
            ->icon('heroicon-o-document-plus')
            ->color('gray')
            ->visible(static fn (): bool => self::offered())
            ->modalDescription(__('capell-structured-content-library::widget.place_description'))
            ->modalSubmitActionLabel(__('capell-structured-content-library::widget.place_submit'))
            ->schema([
                Select::make('type')
                    ->label(__('capell-structured-content-library::widget.type'))
                    ->options(StructuredContentType::class)
                    ->required(),
                Select::make('page_id')
                    ->label(__('capell-structured-content-library::widget.page'))
                    ->helperText(__('capell-structured-content-library::widget.page_help'))
                    ->options(static fn (): array => PagesForStructuredContent::options())
                    ->getSearchResultsUsing(static fn (string $search): array => PagesForStructuredContent::options($search))
                    ->getOptionLabelUsing(static function (mixed $value): ?string {
                        $page = is_numeric($value) ? PagesForStructuredContent::find((int) $value) : null;

                        return $page instanceof Page ? PagesForStructuredContent::label($page) : null;
                    })
                    ->searchable()
                    ->required(),
            ])
            ->action(static function (Action $action, array $data): void {
                $type = $data['type'] ?? null;
                $type = $type instanceof StructuredContentType ? $type : StructuredContentType::from((string) $type);

                if (! self::put($type, is_numeric($data['page_id'] ?? null) ? (int) $data['page_id'] : 0)) {
                    $action->halt();
                }
            });
    }

    #[Override]
    public static function getDefaultName(): string
    {
        return 'putOnPage';
    }

    private static function offered(): bool
    {
        return resolve(LayoutWidgetHost::class)->offersComponent(StructuredContentLayoutBuilderBridge::COMPONENT);
    }

    private static function put(StructuredContentType $type, int $pageId): bool
    {
        // Rights may have changed since the window was opened.
        $page = self::offered() ? PagesForStructuredContent::find($pageId) : null;

        if (! $page instanceof Page) {
            return self::refuse('page_unavailable');
        }

        $actor = Filament::auth()->user();

        if ($actor instanceof Authenticatable && FindConflictingContentLockAction::run($page, $actor) instanceof ContentLock) {
            return self::refuse('page_held');
        }

        if (! PlaceStructuredContentOnPageAction::run($type, $page)) {
            return self::refuse('page_has_no_place');
        }

        self::sayWhereItStands($type, $page->refresh());

        return true;
    }

    private static function refuse(string $reason): false
    {
        Notification::make('structured-content-not-placed')
            ->title(__('capell-structured-content-library::widget.not_placed'))
            ->body(__('capell-structured-content-library::widget.' . $reason))
            ->danger()
            ->send();

        return false;
    }

    private static function sayWhereItStands(StructuredContentType $type, Page $page): void
    {
        $address = VisitorAccess::canOpen($page, $page->pageUrl) ? PageUrlPresenter::fullUrl($page->pageUrl) : null;

        Notification::make('structured-content-placed')
            ->title(__('capell-structured-content-library::widget.placed', ['type' => $type->getLabel(), 'page' => e($page->name)]))
            ->body($address === null ? __('capell-structured-content-library::widget.placed_hidden') : __('capell-structured-content-library::widget.placed_live'))
            ->success()
            ->persistent()
            ->actions([
                $address === null
                    ? Action::make('edit-page')
                        ->label(__('capell-structured-content-library::widget.edit_page'))
                        ->url(AdminSurfaceLookup::resource(ResourceEnum::Page)::getUrl('edit', ['record' => $page]))
                        ->button()
                    : Action::make('view-page')
                        ->label(__('capell-structured-content-library::widget.view_page'))
                        ->url($address)
                        ->openUrlInNewTab()
                        ->button(),
            ])
            ->send();
    }
}

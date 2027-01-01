<?php

declare(strict_types=1);

namespace Capell\StructuredContentLibrary\Filament\Resources\StructuredContentItems;

use BackedEnum;
use Capell\Admin\Enums\NavigationGroupEnum;
use Capell\Admin\Filament\ListKit\Contracts\DeclaresListKit;
use Capell\Admin\Filament\ListKit\ListKit;
use Capell\Admin\Filament\ListKit\ListKitChart;
use Capell\Admin\Filament\ListKit\ListKitTile;
use Capell\Admin\Support\SiteScope;
use Capell\Core\Contracts\Permissions\UserAccess;
use Capell\Core\Enums\MediaCollectionEnum;
use Capell\Core\Facades\CapellCore;
use Capell\Core\Models\Language;
use Capell\Core\Models\Site;
use Capell\Core\Support\Permissions\SiteAccess;
use Capell\StructuredContentLibrary\Actions\DescribeStructuredContentAvailabilityAction;
use Capell\StructuredContentLibrary\Actions\EnsurePortableContentHtmlAction;
use Capell\StructuredContentLibrary\Actions\EnsurePortableEditorDocumentAction;
use Capell\StructuredContentLibrary\Actions\InvalidateStructuredContentOrderAction;
use Capell\StructuredContentLibrary\Data\StructuredContentDefinitionData;
use Capell\StructuredContentLibrary\Enums\StructuredContentPayloadField;
use Capell\StructuredContentLibrary\Enums\StructuredContentStatus;
use Capell\StructuredContentLibrary\Enums\StructuredContentType;
use Capell\StructuredContentLibrary\Filament\Components\StructuredContentMediaUpload;
use Capell\StructuredContentLibrary\Filament\Resources\StructuredContentItems\Pages\CreateStructuredContentItem;
use Capell\StructuredContentLibrary\Filament\Resources\StructuredContentItems\Pages\EditStructuredContentItem;
use Capell\StructuredContentLibrary\Filament\Resources\StructuredContentItems\Pages\ListStructuredContentItems;
use Capell\StructuredContentLibrary\Models\StructuredContentItem;
use Capell\StructuredContentLibrary\Providers\StructuredContentLibraryServiceProvider;
use Capell\StructuredContentLibrary\Support\RichEditor\PortableContentPlugin;
use Capell\StructuredContentLibrary\Support\RichEditor\PortableRichEditor;
use Closure;
use Filament\Actions\ActionGroup;
use Filament\Actions\DeleteAction;
use Filament\Actions\DeleteBulkAction;
use Filament\Actions\EditAction;
use Filament\Actions\ForceDeleteBulkAction;
use Filament\Actions\RestoreAction;
use Filament\Actions\RestoreBulkAction;
use Filament\Forms\Components\DateTimePicker;
use Filament\Forms\Components\Field;
use Filament\Forms\Components\Radio;
use Filament\Forms\Components\Repeater;
use Filament\Forms\Components\RichEditor;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Infolists\Components\TextEntry;
use Filament\Resources\Resource;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Schemas\Components\Utilities\Set;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Filters\TrashedFilter;
use Filament\Tables\Table;
use Illuminate\Contracts\Auth\Authenticatable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletingScope;
use Illuminate\Validation\ValidationException;
use Override;

class StructuredContentItemResource extends Resource implements DeclaresListKit
{
    protected static ?string $slug = 'structured-content-library/structured-content-items';

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedRectangleStack;

    protected static ?string $recordTitleAttribute = 'title';

    #[Override]
    public static function form(Schema $configurator): Schema
    {
        return $configurator->components([
            Section::make(fn (?StructuredContentItem $record): string => $record instanceof StructuredContentItem
                ? $record->type->getLabel()
                : __('capell-structured-content-library::admin.choose_type'))
                ->schema([
                    Radio::make('type')
                        ->label(__('capell-structured-content-library::admin.type'))
                        ->hiddenLabel()
                        ->view('capell-structured-content-library::forms.type-cards')
                        ->options(fn (?StructuredContentItem $record): array => $record instanceof StructuredContentItem
                            ? [$record->type->value => $record->type->getLabel()]
                            : self::typeOptions())
                        ->descriptions(self::typeDescriptions())
                        ->columns(['default' => 1, 'md' => 2, 'xl' => 3])
                        ->required()
                        ->live()
                        ->disabled(fn (?StructuredContentItem $record): bool => $record instanceof StructuredContentItem)
                        ->dehydrated()
                        ->helperText(fn (?StructuredContentItem $record): string => $record instanceof StructuredContentItem
                            ? __('capell-structured-content-library::validation.type_locked')
                            : __('capell-structured-content-library::admin.type_choice_help'))
                        ->afterStateUpdated(function (Get $get, Set $set, ?StructuredContentItem $record): void {
                            if ($record instanceof StructuredContentItem) {
                                return;
                            }

                            $set('payload', []);
                            $translations = $get('translations');

                            if (is_array($translations)) {
                                $set('translations', array_map(
                                    static fn (mixed $translation): mixed => is_array($translation) ? [...$translation, 'payload' => []] : $translation,
                                    $translations,
                                ));
                            }
                        }),
                ])
                ->collapsible()
                ->columnSpanFull(),
            Section::make(__('capell-structured-content-library::admin.section_common'))
                ->schema([
                    TextEntry::make('saved_availability')
                        ->label(__('capell-structured-content-library::admin.saved_availability'))
                        ->state(fn (?StructuredContentItem $record): string => $record instanceof StructuredContentItem ? DescribeStructuredContentAvailabilityAction::run($record) : '')
                        ->visible(fn (?StructuredContentItem $record): bool => $record instanceof StructuredContentItem),
                    TextInput::make('title')
                        ->label(__('capell-structured-content-library::admin.title'))
                        ->required()
                        ->maxLength(255),
                    Select::make('status')
                        ->label(__('capell-structured-content-library::admin.status'))
                        ->options(self::statusOptions())
                        ->required()
                        ->default(StructuredContentStatus::Draft->value),
                    Select::make('site_id')
                        ->label(__('capell-structured-content-library::admin.site'))
                        ->helperText(__('capell-structured-content-library::admin.site_help'))
                        ->options(self::siteOptions(...))
                        ->default(fn (): ?int => SiteAccess::current()->isGlobal()
                            ? null
                            : SiteAccess::current()->query(Site::class)->orderBy('name')->first()?->id)
                        ->afterStateHydrated(function (Select $component, ?StructuredContentItem $record): void {
                            if ($record instanceof StructuredContentItem && $record->isShared()) {
                                $component->state('all');
                            }
                        })
                        ->dehydrateStateUsing(fn (int|string|null $state): ?int => $state === 'all' || $state === null ? null : (int) $state)
                        ->required(),
                ])
                ->visible(fn (Get $get): bool => self::payloadTypeFromState($get('type')) instanceof StructuredContentType)
                ->columns(2)
                ->columnSpanFull(),
            Section::make(fn (Get $get): string => ($type = self::payloadTypeFromState($get('type'))) instanceof StructuredContentType
                ? StructuredContentDefinitionData::forType($type)->groupLabel()
                : '')
                ->schema([
                    ...array_map(self::mediaField(...), [MediaCollectionEnum::Image, MediaCollectionEnum::Logo]),
                    ...array_map(self::payloadField(...), StructuredContentPayloadField::cases()),
                ])
                ->visible(fn (Get $get): bool => self::payloadTypeFromState($get('type')) instanceof StructuredContentType)
                ->columns(2)
                ->columnSpanFull(),
            Section::make(__('capell-structured-content-library::admin.section_content'))
                ->schema([
                    self::portableEditor('summary'),
                    self::portableEditor('content'),
                ])
                ->visible(fn (Get $get): bool => self::payloadTypeFromState($get('type')) instanceof StructuredContentType)
                ->columnSpanFull(),
            Section::make(__('capell-structured-content-library::admin.section_advanced'))
                ->schema([
                    TextInput::make('slug')
                        ->label(__('capell-structured-content-library::admin.slug'))
                        ->helperText(__('capell-structured-content-library::admin.slug_help'))
                        ->maxLength(255),
                    TextInput::make('sort_order')
                        ->label(__('capell-structured-content-library::admin.sort_order'))
                        ->integer()
                        ->minValue(0)
                        ->default(0),
                ])
                ->visible(fn (Get $get): bool => self::payloadTypeFromState($get('type')) instanceof StructuredContentType)
                ->collapsed()
                ->columns(2)
                ->columnSpanFull(),
            Section::make(__('capell-structured-content-library::admin.section_publishing'))
                ->schema([
                    DateTimePicker::make('published_at')
                        ->label(__('capell-structured-content-library::admin.published_at'))
                        ->helperText(__('capell-structured-content-library::admin.published_at_help')),
                    DateTimePicker::make('expires_at')
                        ->label(__('capell-structured-content-library::admin.expires_at'))
                        ->helperText(__('capell-structured-content-library::admin.expires_at_help'))
                        ->after('published_at'),
                ])
                ->columns(2)
                ->visible(fn (Get $get): bool => self::payloadTypeFromState($get('type')) instanceof StructuredContentType)
                ->collapsed()
                ->columnSpanFull(),
            Section::make(__('capell-structured-content-library::admin.section_translations'))
                ->description(__('capell-structured-content-library::admin.section_translations_help'))
                ->schema([
                    Repeater::make('translations')
                        ->label(__('capell-structured-content-library::admin.translations'))
                        ->hiddenLabel()
                        ->addActionLabel(__('capell-structured-content-library::admin.translation_add'))
                        ->itemLabel(fn (array $state): ?string => self::languageOptions()[(int) ($state['language_id'] ?? 0)] ?? null)
                        ->collapsible()
                        ->defaultItems(0)
                        ->schema([
                            Select::make('language_id')
                                ->label(__('capell-structured-content-library::admin.translation_language'))
                                ->options(self::languageOptions(...))
                                ->required()
                                ->distinct()
                                ->live(),
                            TextInput::make('title')
                                ->label(__('capell-structured-content-library::admin.title'))
                                ->required()
                                ->maxLength(255),
                            ...array_map(
                                static fn (StructuredContentPayloadField $field): Field => self::payloadField($field, '../../type'),
                                StructuredContentPayloadField::cases(),
                            ),
                            self::portableEditor('summary'),
                            self::portableEditor('content'),
                        ])
                        ->columns(2),
                ])
                ->visible(fn (Get $get): bool => self::payloadTypeFromState($get('type')) instanceof StructuredContentType && self::languageOptions() !== [])
                ->collapsed()
                ->columnSpanFull(),
        ]);
    }

    #[Override]
    public static function table(Table $table): Table
    {
        return ListKit::collapsibleFilters($table)
            ->emptyStateHeading(__('capell-structured-content-library::admin.empty_heading'))
            ->emptyStateDescription(__('capell-structured-content-library::admin.empty_description'))
            ->columns([
                TextColumn::make('title')
                    ->label(__('capell-structured-content-library::admin.title'))
                    ->searchable()
                    ->sortable(),
                TextColumn::make('type')
                    ->label(__('capell-structured-content-library::admin.type'))
                    ->formatStateUsing(fn (StructuredContentType|string|null $state): string => self::formatType($state))
                    ->badge()
                    ->sortable(),
                TextColumn::make('site.name')
                    ->label(__('capell-structured-content-library::admin.site'))
                    ->placeholder(static fn (StructuredContentItem $record): string => $record->isShared()
                        ? __('capell-structured-content-library::admin.all_sites')
                        : __('capell-structured-content-library::admin.deleted_site')),
                TextColumn::make('status')
                    ->label(__('capell-structured-content-library::admin.status'))
                    ->formatStateUsing(fn (StructuredContentStatus|string|null $state): string => self::formatStatus($state))
                    ->badge()
                    ->sortable(),
                TextColumn::make('availability')
                    ->label(__('capell-structured-content-library::admin.availability'))
                    ->state(fn (StructuredContentItem $record): string => DescribeStructuredContentAvailabilityAction::run($record)),
                TextColumn::make('published_at')
                    ->label(__('capell-structured-content-library::admin.published_at'))
                    ->dateTime()
                    ->sortable(),
                TextColumn::make('expires_at')
                    ->label(__('capell-structured-content-library::admin.expires_at'))
                    ->dateTime()
                    ->sortable()
                    ->toggleable(isToggledHiddenByDefault: true),
                TextColumn::make('sort_order')
                    ->label(__('capell-structured-content-library::admin.sort_order'))
                    ->sortable(),
            ])
            ->filters([
                SelectFilter::make('type')
                    ->label(__('capell-structured-content-library::admin.type'))
                    ->options(self::typeOptions()),
                SelectFilter::make('status')
                    ->label(__('capell-structured-content-library::admin.status'))
                    ->options(self::statusOptions()),
                TrashedFilter::make(),
            ])
            ->recordActions([
                EditAction::make(),
                ActionGroup::make([
                    DeleteAction::make()
                        ->modalHeading(__('capell-structured-content-library::structured_content_item.delete_modal.heading'))
                        ->modalDescription(__('capell-structured-content-library::structured_content_item.delete_modal.description')),
                    RestoreAction::make(),
                ])
                    ->color('gray'),
            ])
            ->toolbarActions([
                DeleteBulkAction::make()
                    ->authorizeIndividualRecords('delete')
                    ->modalHeading(__('capell-structured-content-library::structured_content_item.delete_bulk_modal.heading'))
                    ->modalDescription(__('capell-structured-content-library::structured_content_item.delete_bulk_modal.description')),
                RestoreBulkAction::make()->authorizeIndividualRecords('restore'),
                ForceDeleteBulkAction::make()
                    ->authorizeIndividualRecords('forceDelete')
                    ->modalHeading(__('capell-structured-content-library::structured_content_item.force_delete_bulk_modal.heading'))
                    ->modalDescription(__('capell-structured-content-library::structured_content_item.force_delete_bulk_modal.description')),
            ])
            ->reorderable('sort_order')
            ->afterReordering(static function (array $order): void {
                InvalidateStructuredContentOrderAction::run($order);
            })
            ->defaultSort('sort_order');
    }

    /**
     * The items the list shows: deleted items stay hidden until the trashed filter is used.
     *
     * @return Builder<StructuredContentItem>
     */
    #[Override]
    public static function listKitQuery(): Builder
    {
        /** @var Builder<StructuredContentItem> */
        return static::getEloquentQuery()
            ->setEagerLoads([])
            ->whereNull((new StructuredContentItem)->qualifyColumn('deleted_at'));
    }

    #[Override]
    public static function listKitTiles(): array
    {
        return [
            ListKitTile::make('all')
                ->label(__('capell-structured-content-library::admin.all_items'))
                ->icon('heroicon-o-rectangle-stack'),
            self::statusTile(StructuredContentStatus::Published, 'heroicon-o-check-circle', 'success'),
            self::statusTile(StructuredContentStatus::Draft, 'heroicon-o-pencil-square', 'info'),
        ];
    }

    #[Override]
    public static function listKitChart(): ?ListKitChart
    {
        return null;
    }

    #[Override]
    public static function getEloquentQuery(): Builder
    {
        return self::applySiteScope(
            parent::getEloquentQuery()->withoutGlobalScopes([
                SoftDeletingScope::class,
            ]),
        );
    }

    #[Override]
    public static function getModel(): string
    {
        return StructuredContentItem::class;
    }

    #[Override]
    public static function getNavigationGroup(): NavigationGroupEnum
    {
        return NavigationGroupEnum::Website;
    }

    /** @return array{section: string, about: string, words: string} how Capell's Settings screen lists this screen */
    public static function settingsScreen(): array
    {
        return ['section' => 'content', 'about' => (string) __('capell-structured-content-library::admin.settings_screen_about'), 'words' => (string) __('capell-structured-content-library::admin.settings_screen_words')];
    }

    #[Override]
    public static function getNavigationLabel(): string
    {
        return __('capell-structured-content-library::admin.navigation_label');
    }

    #[Override]
    public static function shouldRegisterNavigation(): bool
    {
        return CapellCore::isPackageInstalled(StructuredContentLibraryServiceProvider::$packageName);
    }

    #[Override]
    public static function getModelLabel(): string
    {
        return __('capell-structured-content-library::admin.model_label');
    }

    #[Override]
    public static function getPluralModelLabel(): string
    {
        return __('capell-structured-content-library::admin.plural_model_label');
    }

    #[Override]
    public static function getPages(): array
    {
        return [
            'index' => ListStructuredContentItems::route('/'),
            'create' => CreateStructuredContentItem::route('/create'),
            'edit' => EditStructuredContentItem::route('/{record}/edit'),
        ];
    }

    /**
     * @return list<string>
     */
    public static function payloadFieldsForType(StructuredContentType $type): array
    {
        return StructuredContentDefinitionData::forType($type)->fieldNames();
    }

    private static function portableEditor(string $name): RichEditor
    {
        return PortableRichEditor::make($name)
            ->plugins([new PortableContentPlugin])
            ->label(__('capell-structured-content-library::admin.' . $name))
            ->helperText(__('capell-structured-content-library::admin.content_help'))
            ->toolbarButtons([
                ['paragraph', 'h2', 'h3', 'h4'],
                ['bold', 'italic', 'link'],
                ['bulletList', 'orderedList', 'blockquote', 'code', 'codeBlock'],
                ['undo', 'redo'],
            ])
            ->floatingToolbars([])
            ->fileAttachments(false)
            ->dehydrateStateUsing(fn (?string $state): ?string => in_array($state, ['', '<p></p>'], true) ? null : $state)
            ->rules([
                fn (RichEditor $component): Closure => function (string $attribute, mixed $value, Closure $fail) use ($component): void {
                    try {
                        EnsurePortableEditorDocumentAction::run($component->getRawState());
                        $html = $component->getState();

                        if (! is_string($html)) {
                            $fail(__('capell-structured-content-library::validation.portable_content'));

                            return;
                        }

                        EnsurePortableContentHtmlAction::run($html);
                    } catch (ValidationException) {
                        $fail(__('capell-structured-content-library::validation.portable_content'));
                    }
                },
            ]);
    }

    /** A tile counting the items with one status; clicking it applies the same status filter. */
    private static function statusTile(StructuredContentStatus $status, string $icon, string $color): ListKitTile
    {
        return ListKitTile::make($status->value)
            ->label($status->getLabel())
            ->icon($icon)
            ->color($color)
            ->query(fn (Builder $query): Builder => $query->where($query->qualifyColumn('status'), $status->value))
            ->filters(['status' => ['value' => $status->value]]);
    }

    /** @return array<int, string> */
    private static function languageOptions(): array
    {
        return once(static function (): array {
            $options = [];

            foreach (Language::query()->ordered()->get(['id', 'name']) as $language) {
                $options[(int) $language->id] = (string) $language->name;
            }

            return $options;
        });
    }

    /** @return array<int|string, string> */
    private static function siteOptions(): array
    {
        $access = SiteAccess::current();
        $sites = [];

        foreach ($access->query(Site::class)->orderBy('name')->get() as $site) {
            $sites[$site->id] = $site->name;
        }

        return $access->isGlobal()
            ? ['all' => __('capell-structured-content-library::admin.all_sites')] + $sites
            : $sites;
    }

    private static function mediaField(MediaCollectionEnum $collection): Field
    {
        return StructuredContentMediaUpload::make($collection)
            ->visible(fn (Get $get): bool => ($type = self::payloadTypeFromState($get('type'))) instanceof StructuredContentType
                && StructuredContentDefinitionData::forType($type)->mediaCollection() === $collection);
    }

    private static function payloadField(StructuredContentPayloadField $definition, string $typePath = 'type'): Field
    {
        $field = $definition->isMultiline()
            ? Textarea::make('payload.' . $definition->value)->rows(3)
            : TextInput::make('payload.' . $definition->value);

        return $field
            ->label($definition->label())
            ->required($definition->isRequired())
            ->rules(fn (): array => $definition->rules())
            ->visible(fn (Get $get): bool => self::isPayloadFieldVisible($get, $definition->value, $typePath));
    }

    /** @return array<string, string> */
    private static function typeDescriptions(): array
    {
        $descriptions = [];

        foreach (StructuredContentType::cases() as $type) {
            $definition = StructuredContentDefinitionData::forType($type);
            $descriptions[$type->value] = $definition->description() . ' ' . $definition->example();
        }

        return $descriptions;
    }

    /**
     * A record with the scope key "global" is visible portfolio-wide, mirroring
     * the model's own visibleToSite() scope. Without this, the admin table lists
     * every site's items to any actor with view_any, regardless of which
     * site(s) they are assigned to.
     *
     * @param  Builder<Model>  $query
     * @return Builder<Model>
     */
    private static function applySiteScope(Builder $query): Builder
    {
        $actor = auth()->user();

        if (! $actor instanceof Authenticatable || SiteScope::isGlobalActor($actor)) {
            return $query;
        }

        $assignedSiteIds = resolve(UserAccess::class)->assignedSiteIds($actor);

        return $query->where(function (Builder $query) use ($assignedSiteIds): void {
            $query->where('site_scope_key', StructuredContentItem::scopeKeyForSiteId(null));

            if ($assignedSiteIds->isNotEmpty()) {
                $query->orWhereIn('site_id', $assignedSiteIds);
            }
        });
    }

    /**
     * @return array<string, string>
     */
    private static function typeOptions(): array
    {
        $options = [];

        foreach (StructuredContentType::cases() as $type) {
            $options[$type->value] = $type->getLabel();
        }

        return $options;
    }

    /**
     * @return array<string, string>
     */
    private static function statusOptions(): array
    {
        $options = [];

        foreach (StructuredContentStatus::cases() as $status) {
            $options[$status->value] = $status->getLabel();
        }

        return $options;
    }

    private static function isPayloadFieldVisible(Get $get, string $field, string $typePath = 'type'): bool
    {
        $type = self::payloadTypeFromState($get($typePath));

        return $type instanceof StructuredContentType
            && in_array($field, self::payloadFieldsForType($type), true);
    }

    private static function payloadTypeFromState(mixed $state): ?StructuredContentType
    {
        if ($state instanceof StructuredContentType) {
            return $state;
        }

        return is_string($state) ? StructuredContentType::tryFrom($state) : null;
    }

    private static function formatType(StructuredContentType|string|null $state): string
    {
        if ($state instanceof StructuredContentType) {
            return $state->getLabel();
        }

        if (is_string($state) && ($type = StructuredContentType::tryFrom($state)) instanceof StructuredContentType) {
            return $type->getLabel();
        }

        return '';
    }

    private static function formatStatus(StructuredContentStatus|string|null $state): string
    {
        if ($state instanceof StructuredContentStatus) {
            return $state->getLabel();
        }

        if (is_string($state) && ($status = StructuredContentStatus::tryFrom($state)) instanceof StructuredContentStatus) {
            return $status->getLabel();
        }

        return '';
    }
}

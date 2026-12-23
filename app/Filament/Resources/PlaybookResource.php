<?php

namespace App\Filament\Resources;

use App\Filament\Resources\PlaybookResource\Pages;
use App\Models\Playbook;
use App\Models\Tag;
use App\Support\BusinessCategoryOptions;
use Filament\Actions;
use Filament\Forms;
use Filament\Resources\Resource;
use Filament\Schemas;
use Filament\Schemas\Schema;
use Filament\Tables;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Str;

class PlaybookResource extends Resource
{
    protected static ?string $model = Playbook::class;

    public static function getNavigationIcon(): string
    {
        return 'heroicon-o-bookmark';
    }

    protected static ?int $navigationSort = 5;

    public static function getNavigationGroup(): ?string
    {
        return __('common.nav_group_leads');
    }

    public static function getNavigationLabel(): string
    {
        return __('playbooks.nav_label');
    }

    public static function getModelLabel(): string
    {
        return __('playbooks.resource_label');
    }

    public static function getPluralModelLabel(): string
    {
        return __('playbooks.resource_label_plural');
    }

    // ─── Form ─────────────────────────────────────────────────────────────────

    public static function form(Schema $schema): Schema
    {
        return $schema->schema(static::getFormSchema());
    }

    /**
     * @param  array<string, mixed>  $defaults
     * @return array<int, Schemas\Components\Component>
     */
    public static function getFormSchema(array $defaults = []): array
    {
        $filters = is_array($defaults['filters'] ?? null) ? $defaults['filters'] : [];

        return [
            Schemas\Components\Section::make()->columns(2)->schema([
                Forms\Components\TextInput::make('name')
                    ->label(__('playbooks.field_name'))
                    ->default($defaults['name'] ?? null)
                    ->required()
                    ->maxLength(255),

                Forms\Components\Toggle::make('is_active')
                    ->label(__('playbooks.field_is_active'))
                    ->default($defaults['is_active'] ?? true)
                    ->columnSpanFull(),
            ]),

            Schemas\Components\Section::make(__('playbooks.section_filters'))->schema([
                Forms\Components\Select::make('filters.has_website')
                    ->label(__('playbooks.filter_has_website'))
                    ->options([
                        '' => __('prospecting.any'),
                        '1' => __('prospecting.yes'),
                        '0' => __('prospecting.no'),
                    ])
                    ->default($filters['has_website'] ?? (! empty($filters['no_website']) ? 0 : null)),

                Forms\Components\Select::make('filters.has_email')
                    ->label(__('playbooks.filter_has_email'))
                    ->options([
                        '' => __('prospecting.any'),
                        '1' => __('prospecting.yes'),
                        '0' => __('prospecting.no'),
                    ])
                    ->default($filters['has_email'] ?? null),

                Forms\Components\Select::make('filters.has_phone')
                    ->label(__('playbooks.filter_has_phone'))
                    ->options([
                        '' => __('prospecting.any'),
                        '1' => __('prospecting.yes'),
                        '0' => __('prospecting.no'),
                    ])
                    ->default($filters['has_phone'] ?? null),

                Forms\Components\TextInput::make('filters.rating_min')
                    ->label(__('playbooks.filter_rating_min'))
                    ->numeric()
                    ->minValue(0)
                    ->maxValue(5)
                    ->step(0.1)
                    ->default($filters['rating_min'] ?? null),

                Forms\Components\TextInput::make('filters.rating_max')
                    ->label(__('playbooks.filter_rating_max'))
                    ->numeric()
                    ->minValue(0)
                    ->maxValue(5)
                    ->step(0.1)
                    ->default($filters['rating_max'] ?? null),

                Forms\Components\TextInput::make('filters.review_count_min')
                    ->label(__('playbooks.filter_review_count_min'))
                    ->numeric()
                    ->minValue(0)
                    ->default($filters['review_count_min'] ?? null),

                Forms\Components\TextInput::make('filters.review_count_max')
                    ->label(__('playbooks.filter_review_count_max'))
                    ->numeric()
                    ->minValue(0)
                    ->default($filters['review_count_max'] ?? null),

                Forms\Components\Select::make('filters.categories')
                    ->label(__('playbooks.filter_categories'))
                    ->options(BusinessCategoryOptions::all())
                    ->getOptionLabelsUsing(BusinessCategoryOptions::labels(...))
                    ->getSearchResultsUsing(BusinessCategoryOptions::search(...))
                    ->multiple()
                    ->searchable()
                    ->preload()
                    ->default($filters['categories'] ?? []),

                Forms\Components\Select::make('filters.tags')
                    ->label(__('playbooks.filter_tags'))
                    ->multiple()
                    ->searchable()
                    ->preload()
                    ->options(
                        fn () => Tag::query()
                            ->where(function (Builder $query): void {
                                $query->whereNull('business_id')
                                    ->orWhere('business_id', filament()->getTenant()->getKey());
                            })
                            ->orderBy('name')
                            ->pluck('name', 'id')
                    )
                    ->createOptionForm([
                        Forms\Components\TextInput::make('name')
                            ->required()
                            ->maxLength(255),
                        Forms\Components\ColorPicker::make('color')
                            ->default('#6b7280')
                            ->required(),
                    ])
                    ->createOptionUsing(fn (array $data): int => static::createTag($data)),
            ]),
        ];
    }

    // ─── Table ────────────────────────────────────────────────────────────────

    public static function table(Table $table): Table
    {
        return $table
            ->columns([
                Tables\Columns\TextColumn::make('name')
                    ->label(__('playbooks.field_name'))
                    ->searchable()
                    ->sortable()
                    ->weight('semibold'),

                Tables\Columns\IconColumn::make('is_active')
                    ->label(__('playbooks.field_is_active'))
                    ->boolean()
                    ->sortable(),

                Tables\Columns\TextColumn::make('filter_summary')
                    ->label(__('playbooks.column_filter_summary'))
                    ->getStateUsing(fn (Playbook $record): string => $record->filterSummary()),
            ])
            ->defaultSort('sort_order')
            ->filters([
                Tables\Filters\TernaryFilter::make('is_active')
                    ->label(__('playbooks.field_is_active')),
            ])
            ->actions([
                Actions\EditAction::make()
                    ->visible(fn (Playbook $record): bool => ! $record->isGlobal()),
                Actions\DeleteAction::make()
                    ->visible(fn (Playbook $record): bool => ! $record->isGlobal()),
            ])
            ->bulkActions([
                Actions\BulkActionGroup::make([
                    Actions\DeleteBulkAction::make()
                        ->authorizeIndividualRecords('delete'),
                ]),
            ]);
    }

    // ─── Pages ────────────────────────────────────────────────────────────────

    public static function getPages(): array
    {
        return [
            'index' => Pages\ListPlaybooks::route('/'),
            'create' => Pages\CreatePlaybook::route('/create'),
            'edit' => Pages\EditPlaybook::route('/{record}/edit'),
        ];
    }

    public static function getEloquentQuery(): Builder
    {
        $businessId = (int) filament()->getTenant()->getKey();

        return parent::getEloquentQuery()
            ->where(function (Builder $query) use ($businessId): void {
                $query->whereNull('business_id')
                    ->orWhere('business_id', $businessId);
            });
    }

    /**
     * @param  array{name: string, color: string}  $data
     */
    public static function createTag(array $data): int
    {
        $baseSlug = Str::slug($data['name']) ?: 'tag';
        $slug = $baseSlug;
        $suffix = 2;

        while (Tag::where('slug', $slug)->exists()) {
            $slug = $baseSlug.'-'.$suffix++;
        }

        return Tag::create([
            'business_id' => filament()->getTenant()->getKey(),
            'name' => $data['name'],
            'slug' => $slug,
            'color' => $data['color'],
        ])->getKey();
    }
}

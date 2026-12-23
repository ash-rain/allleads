<?php

namespace App\Filament\Pages;

use App\Filament\Resources\PlaybookResource;
use App\Filament\Resources\TerritoryResource;
use App\Jobs\ImportProspectingResultsJob;
use App\Jobs\RunProspectingSearchJob;
use App\Models\Playbook;
use App\Models\ProspectingResult;
use App\Models\ProspectingSession;
use App\Models\Tag;
use App\Models\Territory;
use App\Models\User;
use App\Support\BusinessCategoryOptions;
use App\Traits\HasPlaybooks;
use Filament\Forms;
use Filament\Forms\Concerns\InteractsWithForms;
use Filament\Forms\Contracts\HasForms;
use Filament\Notifications\Notification;
use Filament\Pages\Page;
use Filament\Schemas\Components\Fieldset;
use Filament\Schemas\Schema;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Support\Collection;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Livewire\WithPagination;

class Prospecting extends Page implements HasForms
{
    use HasPlaybooks, InteractsWithForms, WithPagination;

    protected static ?int $navigationSort = 1;

    protected string $view = 'filament.pages.prospecting';

    public static function getNavigationIcon(): string
    {
        return 'heroicon-o-magnifying-glass-circle';
    }

    public static function getNavigationGroup(): ?string
    {
        return __('common.nav_group_leads');
    }

    public static function getNavigationLabel(): string
    {
        return __('prospecting.discover_leads');
    }

    protected static ?string $title = null;

    // ─── Search Form State ───────────────────────────────────────────────────
    public ?int $territory_id = null;

    public array $search_queries = [];

    public ?float $min_rating = null;

    public ?float $max_rating = null;

    public ?int $min_reviews = null;

    public ?int $max_reviews = null;

    public ?int $has_website = null;

    public ?int $has_phone = null;

    public ?int $has_email = null;

    // ─── Session State ───────────────────────────────────────────────────────
    public ?int $activeSessionId = null;

    public array $selectedResultIds = [];

    public ?int $resultPlaybookId = null;

    public string $activeTab = 'discover';

    public int $searchesPerPage = 5;

    // ─── Import Form State ───────────────────────────────────────────────────
    public ?int $assign_to = null;

    public array $tag_ids = [];

    public function getTitle(): string
    {
        return static::$title ?? __('prospecting.discover_leads');
    }

    public function mount(): void
    {
        $this->territory_id ??= $this->mostRecentTerritoryId();
    }

    protected function getForms(): array
    {
        return ['searchForm', 'importForm'];
    }

    public function setTab(string $tab): void
    {
        if (! in_array($tab, ['discover', 'results'], true)) {
            return;
        }

        $this->activeTab = $tab;
    }

    public function updatedSearchesPerPage(): void
    {
        $this->resetPage('searchesPage');
    }

    // ─── Search Form ─────────────────────────────────────────────────────────

    public function searchForm(Schema $form): Schema
    {
        return $form->schema([
            Forms\Components\Select::make('territory_id')
                ->label(__('prospecting.territory'))
                ->options(fn () => Territory::where('business_id', filament()->getTenant()->getKey())
                    ->pluck('name', 'id'))
                ->default(fn (): ?int => $this->mostRecentTerritoryId())
                ->searchable()
                ->required()
                ->createOptionForm([
                    Forms\Components\TextInput::make('name')
                        ->label(__('prospecting.territory_name'))
                        ->required(),
                    Forms\Components\TextInput::make('radius_km')
                        ->label(__('prospecting.radius_km'))
                        ->numeric()
                        ->default(10)
                        ->suffix('km')
                        ->required(),
                    TerritoryResource::locationSearchField(),
                    Forms\Components\TextInput::make('latitude')
                        ->label(__('prospecting.latitude'))
                        ->numeric()
                        ->required(),
                    Forms\Components\TextInput::make('longitude')
                        ->label(__('prospecting.longitude'))
                        ->numeric()
                        ->required(),
                ])
                ->createOptionUsing(function (array $data): int {
                    $territory = Territory::create([
                        'business_id' => filament()->getTenant()->getKey(),
                        'created_by' => auth()->id(),
                        ...$data,
                    ]);

                    return $territory->id;
                }),

            Forms\Components\Select::make('search_queries')
                ->label(__('prospecting.search_query'))
                ->placeholder(__('prospecting.search_query_placeholder'))
                ->options(BusinessCategoryOptions::all())
                ->getOptionLabelsUsing(BusinessCategoryOptions::labels(...))
                ->getSearchResultsUsing(BusinessCategoryOptions::search(...))
                ->multiple()
                ->searchable()
                ->preload()
                ->required(),

            Forms\Components\Select::make('selectedPlaybookId')
                ->label(__('prospecting.playbook'))
                ->options(fn () => $this->getPlaybookOptions())
                ->getOptionLabelsUsing(fn (array $values): array => $this->getPlaybookOptionLabels($values))
                ->getSearchResultsUsing(fn (string $search): array => $this->getPlaybookSearchResults($search))
                ->placeholder(__('prospecting.choose_playbook'))
                ->searchable()
                ->preload()
                ->live()
                ->afterStateUpdated(fn (mixed $state) => $this->populateFiltersFromPlaybook(
                    filled($state) ? (int) $state : null,
                ))
                ->createOptionForm(fn (): array => PlaybookResource::getFormSchema(
                    $this->playbookCreateDefaults(),
                ))
                ->createOptionUsing(fn (array $data): int => Playbook::create([
                    ...$data,
                    'business_id' => filament()->getTenant()->getKey(),
                ])->getKey())
                ->helperText(__('prospecting.playbook_helper'))
                ->columnSpanFull(),

            Fieldset::make(__('prospecting.filters'))
                ->columns(4)
                ->schema([
                    Forms\Components\TextInput::make('min_rating')
                        ->label(__('prospecting.min_rating'))
                        ->numeric()
                        ->minValue(0)
                        ->maxValue(5)
                        ->step(0.1),

                    Forms\Components\TextInput::make('max_rating')
                        ->label(__('prospecting.max_rating'))
                        ->numeric()
                        ->minValue(0)
                        ->maxValue(5)
                        ->step(0.1),

                    Forms\Components\TextInput::make('min_reviews')
                        ->label(__('prospecting.min_reviews'))
                        ->numeric()
                        ->minValue(0),

                    Forms\Components\TextInput::make('max_reviews')
                        ->label(__('prospecting.max_reviews'))
                        ->numeric()
                        ->minValue(0),

                    Forms\Components\Select::make('has_website')
                        ->label(__('prospecting.has_website'))
                        ->options([
                            '' => __('prospecting.any'),
                            '1' => __('prospecting.yes'),
                            '0' => __('prospecting.no'),
                        ]),

                    Forms\Components\Select::make('has_phone')
                        ->label(__('prospecting.has_phone'))
                        ->options([
                            '' => __('prospecting.any'),
                            '1' => __('prospecting.yes'),
                            '0' => __('prospecting.no'),
                        ]),

                    Forms\Components\Select::make('has_email')
                        ->label(__('prospecting.has_email'))
                        ->options([
                            '' => __('prospecting.any'),
                            '1' => __('prospecting.yes'),
                            '0' => __('prospecting.no'),
                        ]),

                ]),
        ]);
    }

    public function importForm(Schema $form): Schema
    {
        return $form->schema([
            Forms\Components\Select::make('tag_ids')
                ->label(__('prospecting.tags'))
                ->multiple()
                ->searchable()
                ->preload()
                ->options(fn (): array => $this->getTagOptions())
                ->createOptionForm([
                    Forms\Components\TextInput::make('name')
                        ->required()
                        ->maxLength(255),
                    Forms\Components\ColorPicker::make('color')
                        ->default('#6b7280')
                        ->required(),
                ])
                ->createOptionUsing(fn (array $data): int => PlaybookResource::createTag($data)),
        ]);
    }

    // ─── Actions ─────────────────────────────────────────────────────────────

    public function startSearch(): void
    {
        $businessId = (int) filament()->getTenant()->getKey();

        $this->validate([
            'territory_id' => [
                'required',
                Rule::exists('territories', 'id')->where('business_id', $businessId),
            ],
            'search_queries' => ['required', 'array', 'min:1'],
            'search_queries.*' => ['required', 'string', 'max:255', 'distinct:strict'],
            'selectedPlaybookId' => [
                'nullable',
                Rule::exists('playbooks', 'id')
                    ->where(function ($query) use ($businessId): void {
                        $query->whereNull('business_id')
                            ->orWhere(function ($query) use ($businessId): void {
                                $query->where('business_id', $businessId)
                                    ->where('is_active', true);
                            });
                    }),
            ],
            'min_rating' => ['nullable', 'numeric', 'min:0', 'max:5'],
            'max_rating' => ['nullable', 'numeric', 'min:0', 'max:5'],
            'min_reviews' => ['nullable', 'integer', 'min:0'],
            'max_reviews' => ['nullable', 'integer', 'min:0'],
            'has_website' => ['nullable', 'in:0,1'],
            'has_phone' => ['nullable', 'in:0,1'],
            'has_email' => ['nullable', 'in:0,1'],
        ]);

        $territory = Territory::where('business_id', $businessId)->findOrFail($this->territory_id);
        $filters = $this->manualFilters();
        $searchQueries = collect($this->search_queries)
            ->map(fn (string $query): string => trim($query))
            ->filter()
            ->unique()
            ->values()
            ->all();
        $searchLabel = collect($searchQueries)->implode(', ');
        $filters['search_queries'] = $searchQueries;

        $session = ProspectingSession::create([
            'business_id' => $businessId,
            'territory_id' => $territory->id,
            'search_query' => Str::limit($searchLabel, 255),
            'filters' => $filters,
            'status' => ProspectingSession::STATUS_PENDING,
            'created_by' => auth()->id(),
        ]);

        $this->activeSessionId = $session->id;
        $this->activeTab = 'results';
        $this->resetPage('searchesPage');

        RunProspectingSearchJob::dispatch($session->id);

        Notification::make()
            ->title(__('prospecting.search_started'))
            ->body(__('prospecting.search_started_body', ['query' => $searchLabel, 'territory' => $territory->name]))
            ->info()
            ->send();
    }

    public function updatedSelectedPlaybookId(mixed $playbookId): void
    {
        $this->populateFiltersFromPlaybook(filled($playbookId) ? (int) $playbookId : null);
    }

    private function populateFiltersFromPlaybook(?int $playbookId): void
    {
        if (! $playbookId) {
            return;
        }

        $playbook = Playbook::selectableBy((int) filament()->getTenant()->getKey())
            ->find($playbookId);

        if (! $playbook) {
            return;
        }

        /** @var array<string, mixed>|null $filters */
        $filters = $playbook->filters;
        $filters ??= [];

        $this->min_rating = is_numeric($filters['rating_min'] ?? null)
            ? (float) $filters['rating_min']
            : null;
        $this->max_rating = is_numeric($filters['rating_max'] ?? null)
            ? (float) $filters['rating_max']
            : null;
        $hasWebsite = $filters['has_website']
            ?? (! empty($filters['no_website']) ? false : null);
        $this->has_website = is_bool($hasWebsite) ? (int) $hasWebsite : null;
        $this->has_phone = is_bool($filters['has_phone'] ?? null)
            ? (int) $filters['has_phone']
            : null;
        $this->has_email = is_bool($filters['has_email'] ?? null)
            ? (int) $filters['has_email']
            : null;
        if (is_array($filters['categories'] ?? null)) {
            $this->search_queries = array_values($filters['categories']);
        }
        $this->min_reviews = is_numeric($filters['review_count_min'] ?? null)
            ? (int) $filters['review_count_min']
            : null;
        $this->max_reviews = is_numeric($filters['review_count_max'] ?? null)
            ? (int) $filters['review_count_max']
            : null;
    }

    /**
     * @return array<string, mixed>
     */
    private function playbookCreateDefaults(): array
    {
        return [
            'is_active' => true,
            'filters' => [
                'has_website' => $this->has_website !== null ? (bool) $this->has_website : null,
                'has_phone' => $this->has_phone !== null ? (bool) $this->has_phone : null,
                'has_email' => $this->has_email !== null ? (bool) $this->has_email : null,
                'rating_min' => $this->min_rating,
                'rating_max' => $this->max_rating,
                'review_count_min' => $this->min_reviews,
                'review_count_max' => $this->max_reviews,
                'categories' => array_values($this->search_queries),
            ],
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private function manualFilters(): array
    {
        return array_filter([
            'min_rating' => $this->min_rating,
            'max_rating' => $this->max_rating,
            'min_reviews' => $this->min_reviews,
            'max_reviews' => $this->max_reviews,
            'has_website' => $this->has_website !== null ? (bool) $this->has_website : null,
            'has_phone' => $this->has_phone !== null ? (bool) $this->has_phone : null,
            'has_email' => $this->has_email !== null ? (bool) $this->has_email : null,
        ], fn ($value) => $value !== null);
    }

    public function loadSession(int $sessionId): void
    {
        $session = ProspectingSession::query()
            ->where('business_id', filament()->getTenant()->getKey())
            ->findOrFail($sessionId);

        $session->refreshCounts();
        $this->activeSessionId = $session->id;
        $this->activeTab = 'results';
        $this->resultPlaybookId = null;
        $this->resetPage('searchesPage');
        $this->selectedResultIds = $session->results()
            ->where('status', ProspectingResult::STATUS_SELECTED)
            ->pluck('id')
            ->all();
    }

    // ─── Result Selection ────────────────────────────────────────────────────

    public function toggleResult(int $resultId): void
    {
        $result = $this->activeResult($resultId);

        if (! $result
            || in_array($result->status, [
                ProspectingResult::STATUS_IMPORTED,
                ProspectingResult::STATUS_DUPLICATE,
            ], true)) {
            return;
        }

        if (in_array($resultId, $this->selectedResultIds)) {
            $this->selectedResultIds = array_values(array_diff($this->selectedResultIds, [$resultId]));
            $result->update(['status' => ProspectingResult::STATUS_NEW]);
        } else {
            $this->selectedResultIds[] = $resultId;
            $result->update(['status' => ProspectingResult::STATUS_SELECTED]);
        }

        $this->dispatchMapResults();
    }

    public function dismissResult(int $resultId): void
    {
        $result = $this->activeResult($resultId);

        if (! $result || $result->isImported()) {
            return;
        }

        $result->update(['status' => ProspectingResult::STATUS_DISMISSED]);
        $this->selectedResultIds = array_values(array_diff($this->selectedResultIds, [$resultId]));

        $this->getActiveSession()?->refreshCounts();
        $this->dispatchMapResults();
    }

    public function selectAll(): void
    {
        $this->resultPlaybookId = null;
        $this->bulkSelect();
    }

    public function updatedResultPlaybookId(mixed $playbookId): void
    {
        $session = $this->getActiveSession();

        if (! $session) {
            return;
        }

        $this->resultPlaybookId = filled($playbookId) ? (int) $playbookId : null;

        $session->results()
            ->where('status', ProspectingResult::STATUS_SELECTED)
            ->update(['status' => ProspectingResult::STATUS_NEW]);

        $this->selectedResultIds = [];

        if ($this->resultPlaybookId === null) {
            $this->dispatchMapResults();

            return;
        }

        $playbook = Playbook::selectableBy((int) filament()->getTenant()->getKey())
            ->find($this->resultPlaybookId);

        if (! $playbook) {
            $this->resultPlaybookId = null;
            $this->dispatchMapResults();

            return;
        }

        $this->bulkSelect(fn ($query) => $playbook->applyToProspectingQuery($query));
    }

    public function clearSelection(): void
    {
        $this->resultPlaybookId = null;
        $session = $this->getActiveSession();

        if (! $session) {
            return;
        }

        $session->results()
            ->where('status', ProspectingResult::STATUS_SELECTED)
            ->update(['status' => ProspectingResult::STATUS_NEW]);

        $this->selectedResultIds = [];
        $this->dispatchMapResults();
    }

    private function bulkSelect(?\Closure $additionalQuery = null): void
    {
        $session = $this->getActiveSession();

        if (! $session) {
            return;
        }

        $query = $session->results()
            ->where('status', ProspectingResult::STATUS_NEW)
            ->getQuery();

        if ($additionalQuery) {
            $additionalQuery($query);
        }

        $ids = $query->pluck('id')->all();
        ProspectingResult::whereIn('id', $ids)->update(['status' => ProspectingResult::STATUS_SELECTED]);

        $this->selectedResultIds = array_unique(array_merge($this->selectedResultIds, $ids));
        $this->dispatchMapResults();
    }

    // ─── Import ──────────────────────────────────────────────────────────────

    public function openImportModal(): void
    {
        if (empty($this->selectedResultIds)) {
            Notification::make()
                ->title(__('prospecting.no_results_selected'))
                ->warning()
                ->send();

            return;
        }

        $this->dispatch('open-modal', id: 'import-modal');
    }

    public function importSelected(): void
    {
        $session = $this->getActiveSession();

        if (empty($this->selectedResultIds) || ! $session) {
            return;
        }

        $businessId = (int) filament()->getTenant()->getKey();
        $this->validate([
            'tag_ids' => ['nullable', 'array'],
            'tag_ids.*' => [
                'integer',
                Rule::exists('tags', 'id')->where(
                    fn ($query) => $query
                        ->whereNull('business_id')
                        ->orWhere('business_id', $businessId),
                ),
            ],
        ]);

        $resultIds = $session->results()
            ->whereIn('id', $this->selectedResultIds)
            ->whereIn('status', [
                ProspectingResult::STATUS_NEW,
                ProspectingResult::STATUS_SELECTED,
            ])
            ->pluck('id')
            ->all();

        if ($resultIds === []) {
            return;
        }

        ImportProspectingResultsJob::dispatch(
            sessionId: $session->id,
            resultIds: $resultIds,
            assignTo: $this->assign_to,
            tagIds: $this->tag_ids,
            triggeredBy: auth()->id(),
        );

        $count = count($resultIds);

        Notification::make()
            ->title(__('prospecting.import_started'))
            ->body(__('prospecting.import_started_body', ['count' => $count]))
            ->success()
            ->send();

        $this->dispatch('close-modal', id: 'import-modal');
        $this->selectedResultIds = [];
        $this->assign_to = null;
        $this->tag_ids = [];
    }

    // ─── Computed Properties ─────────────────────────────────────────────────

    public function getActiveSession(): ?ProspectingSession
    {
        if (! $this->activeSessionId) {
            return null;
        }

        return ProspectingSession::with('territory')
            ->where('business_id', filament()->getTenant()->getKey())
            ->find($this->activeSessionId);
    }

    public function getResults(): Collection
    {
        $session = $this->getActiveSession();

        if (! $session) {
            return collect();
        }

        return $session->results()
            ->whereNot('status', ProspectingResult::STATUS_DISMISSED)
            ->orderByRaw("CASE
                WHEN status = 'selected' THEN 0
                WHEN status = 'new' THEN 1
                WHEN status = 'duplicate' THEN 2
                WHEN status = 'imported' THEN 3
                ELSE 4
            END")
            ->orderByDesc('review_rating')
            ->get();
    }

    private function dispatchMapResults(): void
    {
        $this->dispatch('prospecting-results-updated', results: $this->getResults());
    }

    private function activeResult(int $resultId): ?ProspectingResult
    {
        if (! $this->activeSessionId) {
            return null;
        }

        return ProspectingResult::query()
            ->whereHas('session', fn ($query) => $query
                ->where('id', $this->activeSessionId)
                ->where('business_id', filament()->getTenant()->getKey()))
            ->find($resultId);
    }

    public function getRecentSessions(): LengthAwarePaginator
    {
        return ProspectingSession::with('territory')
            ->withCount([
                'results as visible_results_count' => fn ($query) => $query
                    ->where('status', '!=', ProspectingResult::STATUS_DISMISSED),
                'results as filtered_results_count' => fn ($query) => $query
                    ->where('status', ProspectingResult::STATUS_DISMISSED),
            ])
            ->where('business_id', filament()->getTenant()->getKey())
            ->orderByDesc('created_at')
            ->paginate($this->searchesPerPage, pageName: 'searchesPage');
    }

    private function mostRecentTerritoryId(): ?int
    {
        return Territory::where('business_id', filament()->getTenant()->getKey())
            ->latest()
            ->value('id');
    }

    public function getUserOptions(): array
    {
        return User::whereHas('businesses', fn ($q) => $q->where('businesses.id', filament()->getTenant()->getKey()))
            ->pluck('name', 'id')
            ->all();
    }

    public function getTagOptions(): array
    {
        return Tag::where('business_id', filament()->getTenant()->getKey())
            ->pluck('name', 'id')
            ->all();
    }
}

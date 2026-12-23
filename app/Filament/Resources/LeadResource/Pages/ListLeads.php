<?php

namespace App\Filament\Resources\LeadResource\Pages;

use App\Filament\Pages\Prospecting;
use App\Filament\Resources\LeadResource;
use App\Jobs\ImportLeadsJob;
use App\Models\ImportBatch;
use App\Models\Tag;
use App\Models\User;
use App\Traits\HasPlaybooks;
use Filament\Actions;
use Filament\Forms;
use Filament\Notifications\Notification;
use Filament\Resources\Pages\ListRecords;
use Filament\Schemas\Components\EmbeddedTable;
use Filament\Schemas\Components\RenderHook;
use Filament\Schemas\Schema;
use Filament\View\PanelsRenderHook;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

class ListLeads extends ListRecords
{
    use HasPlaybooks;

    protected static string $resource = LeadResource::class;

    protected string $view = 'filament.resources.leads.list-leads';

    protected array $scoreColumns = ['website_score', 'prospect_score', 'avg_intelligence_score'];

    public function content(Schema $schema): Schema
    {
        return $schema->components([
            $this->getTabsContentComponent(),
            RenderHook::make(PanelsRenderHook::RESOURCE_PAGES_LIST_RECORDS_TABLE_BEFORE),
            EmbeddedTable::make(),
            RenderHook::make(PanelsRenderHook::RESOURCE_PAGES_LIST_RECORDS_TABLE_AFTER),
        ]);
    }

    public function sortTable(?string $column = null, ?string $direction = null): void
    {
        if ($direction === null && in_array($column, $this->scoreColumns) && $column !== $this->getTableSortColumn()) {
            $direction = 'desc';
        }

        parent::sortTable($column, $direction);
    }

    protected function getHeaderActions(): array
    {
        return [
            Actions\Action::make('discover')
                ->label(__('prospecting.discover_leads'))
                ->icon('heroicon-o-magnifying-glass-circle')
                ->color('primary')
                ->url(fn (): string => Prospecting::getUrl()),

            Actions\Action::make('import')
                ->label(__('leads.action_import'))
                ->icon('heroicon-o-arrow-up-tray')
                ->schema([
                    Forms\Components\FileUpload::make('file')
                        ->label(__('leads.import_file'))
                        ->acceptedFileTypes(['text/csv', 'text/plain', 'application/vnd.ms-excel'])
                        ->disk('local')
                        ->directory('imports')
                        ->required(),

                    Forms\Components\Select::make('assign_to')
                        ->label(__('leads.import_assign_to'))
                        ->options(fn () => User::orderBy('name')->pluck('name', 'id'))
                        ->searchable()
                        ->nullable(),

                    Forms\Components\Select::make('tags')
                        ->label(__('leads.field_tags'))
                        ->options(fn () => Tag::orderBy('name')->pluck('name', 'id'))
                        ->multiple()
                        ->searchable(),
                ])
                ->action(function (array $data): void {
                    $absolutePath = Storage::disk('local')->path($data['file']);

                    $batch = ImportBatch::create([
                        'business_id' => filament()->getTenant()->getKey(),
                        'uuid' => Str::uuid(),
                        'filename' => basename($data['file']),
                        'status' => 'pending',
                        'progress' => 0,
                        'total' => 0,
                        'created_count' => 0,
                        'updated_count' => 0,
                        'skipped_count' => 0,
                        'failed_count' => 0,
                        'created_by' => Auth::id(),
                    ]);

                    ImportLeadsJob::dispatch(
                        $batch->id,
                        $absolutePath,
                        'text/csv',
                        $data['assign_to'] ?? null,
                        $data['tags'] ?? [],
                        Auth::id(),
                    );

                    Notification::make()
                        ->title(__('leads.import_started'))
                        ->success()
                        ->send();
                }),

            Actions\CreateAction::make(),
        ];
    }
}

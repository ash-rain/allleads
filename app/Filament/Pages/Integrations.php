<?php

namespace App\Filament\Pages;

use App\Models\Business;
use App\Models\IntegrationSetting;
use Filament\Actions\Action;
use Filament\Facades\Filament;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Notifications\Notification;
use Filament\Pages\Page;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Schema;
use Illuminate\Http\Client\PendingRequest;
use Illuminate\Http\Client\Response;
use Illuminate\Support\Facades\Http;

class Integrations extends Page
{
    protected static ?string $title = 'Integrations';

    protected string $view = 'filament.pages.integrations';

    public ?array $data = [];

    public ?int $tenantId = null;

    public static function getNavigationIcon(): string
    {
        return 'heroicon-o-puzzle-piece';
    }

    public static function getNavigationGroup(): ?string
    {
        return 'Settings';
    }

    public static function getNavigationSort(): ?int
    {
        return 15;
    }

    public function mount(int $tenant = 0): void
    {
        $this->tenantId = $tenant ?: Filament::getTenant()?->getKey();
        $this->form->fill($this->getIntegrationSetting()->toArray());
    }

    public function form(Schema $schema): Schema
    {
        return $schema
            ->schema([
                Section::make(__('integrations.foursquare_heading'))
                    ->description(__('integrations.foursquare_description'))
                    ->schema([
                        Toggle::make('foursquare_enabled')
                            ->label(__('integrations.enabled'))
                            ->default(true),

                        TextInput::make('foursquare_api_key')
                            ->label(__('integrations.api_key'))
                            ->password()
                            ->revealable()
                            ->maxLength(4096)
                            ->dehydrateStateUsing(fn (?string $state): ?string => filled($state) ? $state : null)
                            ->helperText(__('integrations.foursquare_help'))
                            ->hint(fn (): string => $this->sourceStatus('foursquare'))
                            ->hintColor(fn (): string => $this->sourceStatusColor('foursquare'))
                            ->hintAction(
                                Action::make('test_foursquare')
                                    ->label(__('integrations.test_connection'))
                                    ->action(fn () => $this->testConnection('foursquare'))
                            )
                            ->columnSpanFull(),
                    ])
                    ->columns(1),

                Section::make(__('integrations.openstreetmap_heading'))
                    ->description(__('integrations.openstreetmap_description'))
                    ->schema([
                        Toggle::make('openstreetmap_enabled')
                            ->label(__('integrations.enabled'))
                            ->default(true),

                        TextInput::make('openstreetmap_api_key')
                            ->label(__('integrations.optional_api_key'))
                            ->password()
                            ->revealable()
                            ->maxLength(4096)
                            ->dehydrateStateUsing(fn (?string $state): ?string => filled($state) ? $state : null)
                            ->helperText(__('integrations.openstreetmap_help'))
                            ->hint(fn (): string => $this->sourceStatus('osm'))
                            ->hintColor(fn (): string => $this->sourceStatusColor('osm'))
                            ->hintAction(
                                Action::make('test_openstreetmap')
                                    ->label(__('integrations.test_connection'))
                                    ->action(fn () => $this->testConnection('osm'))
                            )
                            ->columnSpanFull(),
                    ])
                    ->columns(1),
            ])
            ->statePath('data')
            ->columns(1);
    }

    public function save(): void
    {
        $this->getIntegrationSetting()->update($this->form->getState());

        Notification::make()
            ->title(__('common.saved'))
            ->success()
            ->send();
    }

    public function testConnection(string $source): void
    {
        $keyField = $source === 'foursquare' ? 'foursquare_api_key' : 'openstreetmap_api_key';
        $enabledField = $source === 'foursquare' ? 'foursquare_enabled' : 'openstreetmap_enabled';
        $apiKey = (string) ($this->data[$keyField] ?? '');

        if (! ($this->data[$enabledField] ?? true)) {
            Notification::make()
                ->title(__('integrations.test_disabled'))
                ->warning()
                ->send();

            return;
        }

        if ($source === 'foursquare' && blank($apiKey)) {
            $apiKey = (string) config('services.foursquare.api_key');
        }

        if ($source === 'foursquare' && blank($apiKey)) {
            Notification::make()
                ->title(__('integrations.test_no_key'))
                ->warning()
                ->send();

            return;
        }

        try {
            $this->testRequest(Http::timeout(15)->connectTimeout(10), $source, $apiKey)->throw();

            Notification::make()
                ->title(__('integrations.test_success'))
                ->success()
                ->send();
        } catch (\Throwable $exception) {
            Notification::make()
                ->title(__('integrations.test_failed'))
                ->body($exception->getMessage())
                ->danger()
                ->send();
        }
    }

    protected function getHeaderActions(): array
    {
        return [
            Action::make('save')
                ->label(__('common.save'))
                ->action('save'),
        ];
    }

    private function testRequest(PendingRequest $request, string $source, string $apiKey): Response
    {
        if ($source === 'foursquare') {
            return $request
                ->withHeaders([
                    'Authorization' => $apiKey,
                    'Accept' => 'application/json',
                ])
                ->get('https://api.foursquare.com/v3/places/search', [
                    'query' => 'coffee',
                    'll' => '51.5074,-0.1278',
                    'limit' => 1,
                ]);
        }

        if (filled($apiKey)) {
            $request = $request->withToken($apiKey);
        }

        return $request
            ->withHeaders(['User-Agent' => 'AllLeads/1.0 (integration-test)'])
            ->asForm()
            ->post((string) config('services.osm.endpoints.0'), [
                'data' => '[out:json][timeout:10];node(1);out;',
            ]);
    }

    private function sourceStatus(string $source): string
    {
        $enabledField = $source === 'foursquare' ? 'foursquare_enabled' : 'openstreetmap_enabled';

        if (! ($this->data[$enabledField] ?? true)) {
            return __('integrations.status_disabled');
        }

        if (filled($this->data[$source === 'foursquare' ? 'foursquare_api_key' : 'openstreetmap_api_key'] ?? null)) {
            return __('integrations.status_byok');
        }

        if ($source === 'foursquare') {
            return filled(config('services.foursquare.api_key'))
                ? __('integrations.status_platform')
                : __('integrations.status_needs_key');
        }

        return __('integrations.status_public');
    }

    private function sourceStatusColor(string $source): string
    {
        return match ($this->sourceStatus($source)) {
            __('integrations.status_disabled') => 'gray',
            __('integrations.status_needs_key') => 'danger',
            default => 'success',
        };
    }

    private function getIntegrationSetting(): IntegrationSetting
    {
        /** @var Business $business */
        $business = $this->tenantId
            ? Business::findOrFail($this->tenantId)
            : Filament::getTenant();

        abort_unless(auth()->user()?->canAccessTenant($business), 403);

        return $business->integrationSettingOrCreate();
    }
}

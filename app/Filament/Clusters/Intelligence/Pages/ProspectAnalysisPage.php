<?php

namespace App\Filament\Clusters\Intelligence\Pages;

use App\Filament\Clusters\Intelligence;
use App\Filament\Resources\LeadResource\Pages\ViewLead;
use App\Jobs\RunProspectAnalysisJob;
use App\Models\Lead;
use App\Models\LeadProspectAnalysis;
use Filament\Actions\Action;
use Filament\Actions\ActionGroup;
use Filament\Notifications\Notification;
use Filament\Pages\Page;
use Filament\Panel;
use Filament\Support\Icons\Heroicon;
use Illuminate\Contracts\Support\Htmlable;

class ProspectAnalysisPage extends Page
{
    protected static ?string $cluster = Intelligence::class;

    protected static bool $shouldRegisterNavigation = false;

    protected string $view = 'filament.clusters.intelligence.pages.prospect-analysis-page';

    protected static ?string $slug = 'prospect-analysis';

    public Lead $lead;

    public function mount(Lead $lead): void
    {
        $this->lead = $lead;
    }

    public function getTitle(): string|Htmlable
    {
        return __('leads.prospect_analysis');
    }

    public static function getNavigationLabel(): string
    {
        return __('leads.prospect_analysis');
    }

    public static function getRoutePath(Panel $panel): string
    {
        return '{lead}/prospect-analysis';
    }

    protected function getHeaderActions(): array
    {
        return [
            Action::make('back_to_dashboard')
                ->label(__('leads.intelligence_dashboard'))
                ->icon('heroicon-o-arrow-left')
                ->color('gray')
                ->url(IntelligenceDashboard::getUrl(['lead' => $this->lead->id])),

            ActionGroup::make([
                Action::make('download_pdf')
                    ->label(__('leads.download_pdf'))
                    ->icon(Heroicon::ArrowDownTray)
                    ->url(fn () => route('intelligence.analysis.pdf', ['lead' => $this->lead->id, 'type' => 'prospect']))
                    ->openUrlInNewTab(),
                Action::make('download_docx')
                    ->label(__('leads.download_docx'))
                    ->icon(Heroicon::DocumentText)
                    ->url(fn () => route('intelligence.analysis.docx', ['lead' => $this->lead->id, 'type' => 'prospect']))
                    ->openUrlInNewTab(),
            ])
                ->label(__('leads.download'))
                ->icon(Heroicon::ArrowDownTray)
                ->button()
                ->color('gray')
                ->visible(fn () => $this->lead->prospectAnalysis?->status === 'completed'),

            Action::make('run_analysis')
                ->label(__('leads.run_analysis'))
                ->icon('heroicon-o-cpu-chip')
                ->color('info')
                ->requiresConfirmation()
                ->modalHeading(__('leads.analysis_confirm_heading'))
                ->modalDescription(__('leads.analysis_confirm_body'))
                ->action(function (): void {
                    LeadProspectAnalysis::updateOrCreate(
                        ['lead_id' => $this->lead->id],
                        [
                            'status' => LeadProspectAnalysis::STATUS_PENDING,
                            'result' => null,
                            'error_message' => null,
                            'started_at' => now(),
                            'completed_at' => null,
                        ],
                    );

                    RunProspectAnalysisJob::dispatch(
                        $this->lead,
                        auth()->id(),
                        filament()->getTenant()?->getKey(),
                    );

                    Notification::make()
                        ->title(__('leads.analysis_queued'))
                        ->success()
                        ->send();
                }),
        ];
    }

    public function getBreadcrumbs(): array
    {
        return [
            ViewLead::getUrl(['record' => $this->lead->id]) => $this->lead->title,
            IntelligenceDashboard::getUrl(['lead' => $this->lead->id]) => __('leads.intelligence_nav_label'),
            __('leads.prospect_analysis'),
        ];
    }
}

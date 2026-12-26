<?php

namespace App\Filament\Widgets;

use App\Filament\Resources\LeadResource\Pages\ViewLead;
use App\Models\LeadActivity;
use Filament\Facades\Filament;
use Filament\Tables;
use Filament\Tables\Table;
use Filament\Widgets\TableWidget as BaseWidget;
use Illuminate\Database\Eloquent\Builder;

class RecentActivityWidget extends BaseWidget
{
    protected static ?int $sort = 8;

    protected int|string|array $columnSpan = 'full';

    public function table(Table $table): Table
    {
        return $table
            ->heading(__('common.recent_activity'))
            ->query(
                LeadActivity::with(['lead.business', 'actor'])
                    ->whereHas(
                        'lead',
                        fn (Builder $query) => $query->where(
                            'business_id',
                            Filament::getTenant()?->getKey(),
                        ),
                    )
                    ->latest()
                    ->limit(20)
            )
            ->columns([
                Tables\Columns\TextColumn::make('created_at')
                    ->label(__('common.when'))
                    ->dateTime('d M H:i')
                    ->sortable(),

                Tables\Columns\TextColumn::make('lead.title')
                    ->label(__('common.lead'))
                    ->searchable()
                    ->url(fn (LeadActivity $record) => $record->lead
                        ? ViewLead::getUrl(
                            ['record' => $record->lead_id],
                            tenant: $record->lead->business,
                        )
                        : null),

                Tables\Columns\TextColumn::make('event')
                    ->label(__('common.event'))
                    ->formatStateUsing(fn ($state) => __("leads.activity_{$state}", [], 'en')),

                Tables\Columns\TextColumn::make('actor.name')
                    ->label(__('common.by'))
                    ->default(__('common.system')),
            ])
            ->paginated(false);
    }
}

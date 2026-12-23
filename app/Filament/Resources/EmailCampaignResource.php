<?php

namespace App\Filament\Resources;

use App\Filament\Resources\EmailCampaignResource\Pages;
use App\Models\EmailCampaign;
use Filament\Actions;
use Filament\Forms;
use Filament\Resources\Resource;
use Filament\Schemas;
use Filament\Schemas\Schema;
use Filament\Tables;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;

class EmailCampaignResource extends Resource
{
    protected static ?string $model = EmailCampaign::class;

    public static function getNavigationIcon(): string
    {
        return 'heroicon-o-megaphone';
    }

    public static function getNavigationGroup(): ?string
    {
        return 'Email & Campaigns';
    }

    public static function getModelLabel(): string
    {
        return __('emails.campaign_resource_label');
    }

    public static function getPluralModelLabel(): string
    {
        return __('emails.campaign_resource_label_plural');
    }

    public static function getNavigationLabel(): string
    {
        return __('emails.campaign_nav_label');
    }

    public static function form(Schema $schema): Schema
    {
        return $schema->schema([
            Schemas\Components\Section::make()->columnSpanFull()->schema([
                Forms\Components\TextInput::make('name')
                    ->label(__('emails.campaign_field_name'))
                    ->required()
                    ->maxLength(255),

                Forms\Components\Select::make('status')
                    ->label(__('emails.campaign_field_status'))
                    ->options([
                        'pending' => __('emails.campaign_status_pending'),
                        'running' => __('emails.campaign_status_running'),
                        'completed' => __('emails.campaign_status_completed'),
                        'failed' => __('emails.campaign_status_failed'),
                    ])
                    ->default('pending')
                    ->required(),
            ]),
        ]);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->columns([
                Tables\Columns\TextColumn::make('name')
                    ->label(__('emails.campaign_field_name'))
                    ->searchable()
                    ->sortable()
                    ->weight('semibold'),

                Tables\Columns\BadgeColumn::make('status')
                    ->label(__('emails.campaign_field_status'))
                    ->formatStateUsing(fn ($state) => __("emails.campaign_status_{$state}"))
                    ->color(fn (string $state) => match ($state) {
                        'pending' => 'gray',
                        'running' => 'info',
                        'completed' => 'success',
                        'failed' => 'danger',
                        default => 'gray',
                    })
                    ->sortable(),

                Tables\Columns\TextColumn::make('lead_count')
                    ->label(__('emails.campaign_field_lead_count'))
                    ->numeric()
                    ->alignCenter(),

                Tables\Columns\TextColumn::make('creator.name')
                    ->label(__('emails.campaign_field_created_by'))
                    ->toggleable(),

                Tables\Columns\TextColumn::make('created_at')
                    ->label(__('common.created_at'))
                    ->since()
                    ->sortable(),
            ])
            ->defaultSort('created_at', 'desc')
            ->actions([
                Actions\EditAction::make(),
            ])
            ->bulkActions([
                Actions\BulkActionGroup::make([
                    Actions\DeleteBulkAction::make(),
                ]),
            ]);
    }

    public static function getPages(): array
    {
        return [
            'index' => Pages\ListEmailCampaigns::route('/'),
            'create' => Pages\CreateEmailCampaign::route('/create'),
            'edit' => Pages\EditEmailCampaign::route('/{record}/edit'),
        ];
    }

    public static function getEloquentQuery(): Builder
    {
        return parent::getEloquentQuery()
            ->where('business_id', filament()->getTenant()->id);
    }
}

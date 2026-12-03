<?php

namespace App\Filament\Resources;

use App\Filament\Resources\AnalyticsEventResource\Pages;
use App\Models\AnalyticsEvent;
use Filament\Resources\Resource;
use Filament\Tables;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Auth;

class AnalyticsEventResource extends Resource
{
    protected static ?string $model = AnalyticsEvent::class;

    protected static ?string $navigationIcon = 'heroicon-o-chart-bar';

    protected static ?string $navigationGroup = 'User & Device';

    protected static ?string $navigationLabel = 'Analytics Events';

    protected static ?string $modelLabel = 'Analytics Event';

    protected static ?string $pluralModelLabel = 'Analytics Events & Funnel';

    protected static ?int $navigationSort = 3;

    public static function canViewAny(): bool
    {
        $u = Auth::user();

        return $u !== null && ($u->hasRole('super_admin') || $u->can('analytics.view'));
    }

    public static function canCreate(): bool
    {
        return false;
    }

    public static function canEdit(Model $record): bool
    {
        return false;
    }

    public static function canDelete(Model $record): bool
    {
        return false;
    }

    public static function table(Table $table): Table
    {
        return $table
            ->defaultSort('event_time', 'desc')
            ->columns([
                Tables\Columns\TextColumn::make('event_time')
                    ->label('Waktu Event')
                    ->dateTime('d M Y H:i:s')
                    ->sortable(),

                Tables\Columns\TextColumn::make('event_name')
                    ->label('Event')
                    ->badge()
                    ->color(fn (string $state): string => match (true) {
                        str_contains($state, 'purchase') => 'success',
                        str_contains($state, 'paywall') => 'warning',
                        str_contains($state, 'share') => 'info',
                        default => 'gray',
                    })
                    ->searchable(),

                Tables\Columns\TextColumn::make('user.name')
                    ->label('User')
                    ->placeholder('Anonim')
                    ->searchable(),

                Tables\Columns\TextColumn::make('installation.install_uuid')
                    ->label('Device UUID')
                    ->limit(18)
                    ->placeholder('-'),

                Tables\Columns\TextColumn::make('app_version')
                    ->label('Versi')
                    ->placeholder('-'),

                Tables\Columns\TextColumn::make('channel')
                    ->label('Channel')
                    ->placeholder('-'),
            ])
            ->filters([
                Tables\Filters\SelectFilter::make('event_name')
                    ->label('Jenis Event')
                    ->options([
                        'first_open' => 'first_open',
                        'app_open' => 'app_open',
                        'project_created' => 'project_created',
                        'calculation_completed' => 'calculation_completed',
                        'share_whatsapp_clicked' => 'share_whatsapp_clicked',
                        'paywall_viewed' => 'paywall_viewed',
                        'purchase_started' => 'purchase_started',
                        'purchase_succeeded' => 'purchase_succeeded',
                    ]),
            ]);
    }

    public static function getPages(): array
    {
        return [
            'index' => Pages\ManageAnalyticsEvents::route('/'),
        ];
    }
}

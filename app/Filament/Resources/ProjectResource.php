<?php

namespace App\Filament\Resources;

use App\Filament\Resources\ProjectResource\Pages;
use App\Models\Project;
use Filament\Infolists;
use Filament\Infolists\Infolist;
use Filament\Resources\Resource;
use Filament\Tables;
use Filament\Tables\Table;

class ProjectResource extends Resource
{
    protected static ?string $model = Project::class;

    protected static ?string $navigationIcon = 'heroicon-o-building-office-2';

    protected static ?string $navigationGroup = 'Master Data';

    protected static ?string $navigationLabel = 'Monitoring Proyek';

    protected static ?string $modelLabel = 'Proyek';

    protected static ?string $pluralModelLabel = 'Monitoring Proyek Tim';

    protected static ?int $navigationSort = 1;

    public static function infolist(Infolist $infolist): Infolist
    {
        return $infolist
            ->columns(3)
            ->schema([
                Infolists\Components\TextEntry::make('name')
                    ->label('Nama Proyek')
                    ->weight('bold'),

                Infolists\Components\TextEntry::make('user.name')
                    ->label('Pemilik / Surveyor'),

                Infolists\Components\TextEntry::make('project_type')
                    ->label('Tipe Bangunan')
                    ->badge(),

                Infolists\Components\TextEntry::make('floors_count')
                    ->label('Jumlah Lantai'),

                Infolists\Components\TextEntry::make('rooms_count')
                    ->label('Jumlah Ruangan'),

                Infolists\Components\TextEntry::make('total_area_m2')
                    ->label('Total Luas')
                    ->suffix(' m²'),

                Infolists\Components\TextEntry::make('estimated_budget_idr')
                    ->label('Estimasi RAB')
                    ->formatStateUsing(fn (int $state): string => 'Rp' . number_format($state, 0, ',', '.')),

                Infolists\Components\TextEntry::make('synced_at')
                    ->label('Terakhir Sync dari HP')
                    ->dateTime('d M Y H:i'),

                Infolists\Components\TextEntry::make('client_uuid')
                    ->label('UUID Perangkat Mobile')
                    ->copyable(),
            ]);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->defaultSort('synced_at', 'desc')
            ->columns([
                Tables\Columns\TextColumn::make('name')
                    ->label('Nama Proyek')
                    ->description(fn (Project $record): string => "Tipe: {$record->project_type}")
                    ->searchable()
                    ->sortable()
                    ->weight('bold'),

                Tables\Columns\TextColumn::make('user.name')
                    ->label('Anggota Tim')
                    ->description(fn (Project $record): string => $record->user?->email ?? '')
                    ->searchable()
                    ->sortable(),

                Tables\Columns\TextColumn::make('floors_count')
                    ->label('Lantai / Ruang')
                    ->state(fn (Project $record): string => "{$record->floors_count} lt · {$record->rooms_count} ruang")
                    ->badge()
                    ->color('info'),

                Tables\Columns\TextColumn::make('total_area_m2')
                    ->label('Luas')
                    ->formatStateUsing(fn (float $state): string => number_format($state, 1, ',', '.') . ' m²')
                    ->sortable(),

                Tables\Columns\TextColumn::make('estimated_budget_idr')
                    ->label('Estimasi RAB')
                    ->formatStateUsing(fn (int $state): string => 'Rp' . number_format($state, 0, ',', '.'))
                    ->sortable()
                    ->weight('bold')
                    ->color('success'),

                Tables\Columns\TextColumn::make('synced_at')
                    ->label('Sync Terakhir')
                    ->dateTime('d M Y H:i')
                    ->placeholder('-')
                    ->sortable(),
            ])
            ->filters([
                Tables\Filters\SelectFilter::make('user_id')
                    ->label('Filter Anggota Tim')
                    ->relationship('user', 'name'),
            ])
            ->actions([
                Tables\Actions\ViewAction::make()->label('Detail'),
                Tables\Actions\DeleteAction::make(),
            ]);
    }

    public static function getPages(): array
    {
        return [
            'index' => Pages\ManageProjects::route('/'),
        ];
    }
}

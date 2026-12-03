<?php

namespace App\Filament\Resources;

use App\Filament\Resources\ActivityLogResource\Pages;
use App\Models\ActivityLog;
use Filament\Infolists;
use Filament\Infolists\Infolist;
use Filament\Resources\Resource;
use Filament\Tables;
use Filament\Tables\Table;

class ActivityLogResource extends Resource
{
    protected static ?string $model = ActivityLog::class;

    protected static ?string $navigationIcon = 'heroicon-o-clipboard-document-list';

    protected static ?string $navigationGroup = 'System';

    protected static ?string $navigationLabel = 'Audit & Log Aktivitas';

    protected static ?string $modelLabel = 'Log Aktivitas';

    protected static ?string $pluralModelLabel = 'Audit & Log Aktivitas';

    protected static ?int $navigationSort = 4;

    public static function infolist(Infolist $infolist): Infolist
    {
        return $infolist
            ->columns(2)
            ->schema([
                Infolists\Components\TextEntry::make('created_at')
                    ->label('Waktu')
                    ->dateTime('d M Y H:i:s'),

                Infolists\Components\TextEntry::make('user.name')
                    ->label('Pengguna')
                    ->placeholder('Sistem'),

                Infolists\Components\TextEntry::make('action')
                    ->label('Aksi')
                    ->badge(),

                Infolists\Components\TextEntry::make('ip_address')
                    ->label('IP Address')
                    ->placeholder('-'),

                Infolists\Components\TextEntry::make('description')
                    ->label('Keterangan')
                    ->columnSpanFull(),
            ]);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->defaultSort('created_at', 'desc')
            ->columns([
                Tables\Columns\TextColumn::make('created_at')
                    ->label('Waktu')
                    ->dateTime('d M Y H:i:s')
                    ->sortable(),

                Tables\Columns\TextColumn::make('user.name')
                    ->label('Pengguna')
                    ->placeholder('Sistem')
                    ->searchable(),

                Tables\Columns\TextColumn::make('action')
                    ->label('Kategori')
                    ->badge()
                    ->color(fn (string $state): string => match (true) {
                        str_starts_with($state, 'package.') => 'success',
                        str_starts_with($state, 'pricebook.') => 'warning',
                        str_starts_with($state, 'project.') => 'info',
                        str_contains($state, 'deactivated') => 'danger',
                        default => 'gray',
                    }),

                Tables\Columns\TextColumn::make('description')
                    ->label('Aktivitas')
                    ->wrap()
                    ->searchable(),

                Tables\Columns\TextColumn::make('ip_address')
                    ->label('IP')
                    ->placeholder('-')
                    ->toggleable(isToggledHiddenByDefault: true),
            ])
            ->actions([
                Tables\Actions\ViewAction::make()->label('Lihat'),
            ]);
    }

    public static function getPages(): array
    {
        return [
            'index' => Pages\ManageActivityLogs::route('/'),
        ];
    }
}

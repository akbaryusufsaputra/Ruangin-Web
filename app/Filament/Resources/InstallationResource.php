<?php

namespace App\Filament\Resources;

use App\Filament\Resources\InstallationResource\Pages;
use App\Models\Installation;
use Filament\Resources\Resource;
use Filament\Tables;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Auth;

class InstallationResource extends Resource
{
    protected static ?string $model = Installation::class;

    protected static ?string $navigationIcon = 'heroicon-o-cpu-chip';

    protected static ?string $navigationGroup = 'User & Device';

    protected static ?string $navigationLabel = 'Installations / Devices';

    protected static ?string $modelLabel = 'Perangkat';

    protected static ?string $pluralModelLabel = 'Perangkat & Instalasi Mobile';

    protected static ?int $navigationSort = 2;

    public static function canViewAny(): bool
    {
        $u = Auth::user();

        return $u !== null && ($u->hasRole('super_admin') || $u->can('analytics.view') || $u->can('mobile_users.view'));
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
        return Auth::user()?->hasRole('super_admin') ?? false;
    }

    public static function table(Table $table): Table
    {
        return $table
            ->defaultSort('last_seen_at', 'desc')
            ->columns([
                Tables\Columns\TextColumn::make('install_uuid')
                    ->label('Install UUID')
                    ->copyable()
                    ->searchable()
                    ->limit(24),

                Tables\Columns\TextColumn::make('user.name')
                    ->label('Pengguna')
                    ->placeholder('Anonim (Belum Login)')
                    ->searchable(),

                Tables\Columns\TextColumn::make('platform')
                    ->label('Platform')
                    ->badge()
                    ->color('info'),

                Tables\Columns\TextColumn::make('app_version')
                    ->label('Versi App')
                    ->badge()
                    ->color('gray'),

                Tables\Columns\TextColumn::make('device_model')
                    ->label('Model HP')
                    ->placeholder('-')
                    ->searchable(),

                Tables\Columns\TextColumn::make('events_count')
                    ->label('Events')
                    ->counts('events')
                    ->badge()
                    ->color('success'),

                Tables\Columns\TextColumn::make('last_seen_at')
                    ->label('Aktif Terakhir')
                    ->dateTime('d M Y H:i')
                    ->sortable(),
            ])
            ->actions([
                Tables\Actions\DeleteAction::make(),
            ]);
    }

    public static function getPages(): array
    {
        return [
            'index' => Pages\ManageInstallations::route('/'),
        ];
    }
}

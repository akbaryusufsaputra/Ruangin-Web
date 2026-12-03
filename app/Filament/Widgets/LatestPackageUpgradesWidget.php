<?php

namespace App\Filament\Widgets;

use App\Models\PackageHistory;
use Filament\Tables;
use Filament\Tables\Table;
use Filament\Widgets\TableWidget as BaseWidget;
use Illuminate\Support\Facades\Auth;

class LatestPackageUpgradesWidget extends BaseWidget
{
    protected static ?int $sort = 2;

    protected int | string | array $columnSpan = 'full';

    protected static ?string $heading = 'Riwayat Upgrade Paket Terbaru (Konfirmasi Manual WA)';

    public static function canView(): bool
    {
        return Auth::user()?->can('packages.view') ?? false;
    }

    public function table(Table $table): Table
    {
        return $table
            ->query(
                PackageHistory::query()
                    ->with(['user', 'toPackage', 'admin'])
                    ->latest()
                    ->limit(5)
            )
            ->paginated(false)
            ->columns([
                Tables\Columns\TextColumn::make('created_at')
                    ->label('Waktu')
                    ->dateTime('d M Y H:i'),

                Tables\Columns\TextColumn::make('user.name')
                    ->label('Pengguna')
                    ->description(fn (PackageHistory $record): string => $record->user?->email ?? '')
                    ->weight('bold'),

                Tables\Columns\TextColumn::make('toPackage.name')
                    ->label('Paket Aktif')
                    ->badge()
                    ->color('success'),

                Tables\Columns\TextColumn::make('amount_paid_idr')
                    ->label('Nominal')
                    ->formatStateUsing(fn (int $state): string => 'Rp' . number_format($state, 0, ',', '.')),

                Tables\Columns\TextColumn::make('expires_at')
                    ->label('Berlaku s/d')
                    ->dateTime('d M Y')
                    ->placeholder('Selamanya'),

                Tables\Columns\TextColumn::make('admin.name')
                    ->label('Diproses Admin')
                    ->placeholder('Sistem'),

                Tables\Columns\TextColumn::make('notes')
                    ->label('Catatan WA')
                    ->placeholder('-')
                    ->limit(50),
            ]);
    }
}

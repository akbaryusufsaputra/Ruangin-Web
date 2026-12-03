<?php

namespace App\Filament\Resources\UserResource\RelationManagers;

use Filament\Resources\RelationManagers\RelationManager;
use Filament\Tables;
use Filament\Tables\Table;

class PackageHistoriesRelationManager extends RelationManager
{
    protected static string $relationship = 'packageHistories';

    protected static ?string $title = 'Riwayat Upgrade & Perubahan Paket (Manual WA)';

    public function table(Table $table): Table
    {
        return $table
            ->defaultSort('created_at', 'desc')
            ->columns([
                Tables\Columns\TextColumn::make('created_at')
                    ->label('Tanggal')
                    ->dateTime('d M Y H:i'),

                Tables\Columns\TextColumn::make('fromPackage.name')
                    ->label('Paket Sebelumnya')
                    ->placeholder('-')
                    ->badge()
                    ->color('gray'),

                Tables\Columns\TextColumn::make('toPackage.name')
                    ->label('Paket Baru')
                    ->badge()
                    ->color('success'),

                Tables\Columns\TextColumn::make('amount_paid_idr')
                    ->label('Nominal')
                    ->formatStateUsing(fn (int $state): string => 'Rp' . number_format($state, 0, ',', '.')),

                Tables\Columns\TextColumn::make('payment_method')
                    ->label('Metode')
                    ->badge()
                    ->formatStateUsing(fn (string $state): string => match ($state) {
                        'manual_wa' => 'Konfirmasi WA',
                        'transfer_bank' => 'Transfer Bank',
                        'promo_admin' => 'Complimentary / Promo',
                        'system_expired' => 'Auto-Downgrade (Expired)',
                        default => $state,
                    })
                    ->color('info'),

                Tables\Columns\TextColumn::make('expires_at')
                    ->label('Berlaku s/d')
                    ->dateTime('d M Y')
                    ->placeholder('Selamanya'),

                Tables\Columns\TextColumn::make('admin.name')
                    ->label('Diubah Oleh')
                    ->placeholder('Sistem'),

                Tables\Columns\TextColumn::make('notes')
                    ->label('Catatan WA / Pembayaran')
                    ->wrap()
                    ->placeholder('-'),
            ]);
    }
}

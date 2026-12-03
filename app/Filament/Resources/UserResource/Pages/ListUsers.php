<?php

namespace App\Filament\Resources\UserResource\Pages;

use App\Filament\Resources\UserResource;
use Filament\Actions;
use Filament\Notifications\Notification;
use Filament\Resources\Pages\ListRecords;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Auth;

class ListUsers extends ListRecords
{
    protected static string $resource = UserResource::class;

    protected function getHeaderActions(): array
    {
        return [
            Actions\Action::make('runExpireCron')
                ->label('Cek & Downgrade Expired')
                ->icon('heroicon-o-clock')
                ->color('warning')
                ->requiresConfirmation()
                ->modalDescription('Jalankan pengecekan cron sekarang untuk mengembalikan seluruh user dengan masa aktif Pro yang sudah lewat ke paket Free + kirim email notifikasi.')
                ->visible(fn (): bool => Auth::user()?->can('packages.manage') ?? false)
                ->action(function (): void {
                    Artisan::call('packages:expire-overdue');
                    $output = trim(Artisan::output());

                    Notification::make()
                        ->title('Pengecekan Masa Aktif Selesai')
                        ->body($output ?: 'Tidak ada akun expired.')
                        ->success()
                        ->send();
                }),

            Actions\CreateAction::make()->label('Tambah User'),
        ];
    }
}

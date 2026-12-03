<?php

namespace App\Filament\Resources\MobileUserResource\Pages;

use App\Filament\Resources\MobileUserResource;
use Filament\Actions;
use Filament\Notifications\Notification;
use Filament\Resources\Pages\ListRecords;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Auth;

class ListMobileUsers extends ListRecords
{
    protected static string $resource = MobileUserResource::class;

    protected function getHeaderActions(): array
    {
        return [
            Actions\Action::make('runExpireCron')
                ->label('Cek & Downgrade Expired')
                ->icon('heroicon-o-clock')
                ->color('warning')
                ->requiresConfirmation()
                ->visible(fn (): bool => Auth::user()?->can('packages.manage') ?? false)
                ->action(function (): void {
                    Artisan::call('packages:expire-overdue');

                    Notification::make()
                        ->title('Pengecekan Masa Aktif Selesai')
                        ->body(trim(Artisan::output()) ?: 'Tidak ada user expired.')
                        ->success()
                        ->send();
                }),

            Actions\CreateAction::make()->label('Tambah User Mobile'),
        ];
    }
}

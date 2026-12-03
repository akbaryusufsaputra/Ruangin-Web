<?php

namespace App\Filament\Resources\AppConfigResource\Pages;

use App\Filament\Resources\AppConfigResource;
use App\Models\AppConfig;
use Filament\Actions;
use Filament\Resources\Pages\ManageRecords;
use Illuminate\Support\Facades\Auth;

class ManageAppConfigs extends ManageRecords
{
    protected static string $resource = AppConfigResource::class;

    protected function getHeaderActions(): array
    {
        return [
            Actions\CreateAction::make()
                ->label('Tambah Config Baru')
                ->after(function (AppConfig $record): void {
                    $record->versions()->create([
                        'version' => 1,
                        'value' => $record->current_value,
                        'change_note' => 'Versi awal',
                        'published_by' => Auth::id(),
                        'published_at' => now(),
                    ]);
                }),
        ];
    }
}

<?php

namespace App\Filament\Resources\PricebookEntryResource\Pages;

use App\Filament\Resources\PricebookEntryResource;
use Filament\Actions;
use Filament\Resources\Pages\ManageRecords;

class ManagePricebookEntries extends ManageRecords
{
    protected static string $resource = PricebookEntryResource::class;

    protected function getHeaderActions(): array
    {
        return [
            Actions\CreateAction::make()->label('Tambah Harga Material'),
        ];
    }
}

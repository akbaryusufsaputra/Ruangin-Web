<?php

namespace App\Filament\Resources\UpgradeRequestResource\Pages;

use App\Filament\Resources\UpgradeRequestResource;
use App\Models\Package;
use App\Models\UpgradeRequest;
use App\Models\User;
use Filament\Actions;
use Filament\Resources\Pages\ManageRecords;

class ManageUpgradeRequests extends ManageRecords
{
    protected static string $resource = UpgradeRequestResource::class;

    protected function getHeaderActions(): array
    {
        return [
            Actions\CreateAction::make()
                ->label('Catat Request Manual')
                ->using(function (array $data): UpgradeRequest {
                    $user = User::findOrFail($data['user_id']);
                    $pkg = Package::findOrFail($data['requested_package_id']);

                    return UpgradeRequest::submitForUser($user, $pkg, $data['user_note'] ?? null);
                }),
        ];
    }
}

<?php

namespace App\Filament\Resources\MobileUserResource\Pages;

use App\Filament\Resources\MobileUserResource;
use App\Mail\WelcomeRegisteredMail;
use Filament\Resources\Pages\CreateRecord;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Mail;

class CreateMobileUser extends CreateRecord
{
    protected static string $resource = MobileUserResource::class;

    protected ?string $plainPassword = null;

    protected function mutateFormDataBeforeCreate(array $data): array
    {
        $this->plainPassword = $data['password'] ?? null;
        $data['user_type'] = 'mobile';

        return $data;
    }

    protected function afterCreate(): void
    {
        $user = $this->record;

        if ($user) {
            if (! $user->hasAnyRole(['staff', 'admin', 'super_admin'])) {
                $user->assignRole('staff');
            }

            if ($user->email) {
                try {
                    Mail::to($user->email)->send(new WelcomeRegisteredMail($user, $this->plainPassword));
                } catch (\Throwable $e) {
                    Log::warning("Gagal mengirim email selamat datang ke {$user->email}: {$e->getMessage()}");
                }
            }
        }
    }

    protected function getRedirectUrl(): string
    {
        return $this->getResource()::getUrl('index');
    }
}

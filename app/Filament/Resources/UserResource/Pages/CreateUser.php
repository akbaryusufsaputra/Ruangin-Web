<?php

namespace App\Filament\Resources\UserResource\Pages;

use App\Filament\Resources\UserResource;
use App\Mail\WelcomeRegisteredMail;
use Filament\Resources\Pages\CreateRecord;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Mail;

class CreateUser extends CreateRecord
{
    protected static string $resource = UserResource::class;

    protected ?string $plainPassword = null;

    protected function mutateFormDataBeforeCreate(array $data): array
    {
        $this->plainPassword = $data['password'] ?? null;
        $data['user_type'] = 'admin';

        return $data;
    }

    protected function afterCreate(): void
    {
        $user = $this->record;

        if ($user && $user->email) {
            try {
                Mail::to($user->email)->send(new WelcomeRegisteredMail($user, $this->plainPassword));
            } catch (\Throwable $e) {
                Log::warning("Gagal mengirim email selamat datang ke {$user->email}: {$e->getMessage()}");
            }
        }
    }

    protected function getRedirectUrl(): string
    {
        return $this->getResource()::getUrl('index');
    }
}

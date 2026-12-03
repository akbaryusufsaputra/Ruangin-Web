<?php

namespace App\Filament\Pages;

use App\Mail\WelcomeRegisteredMail;
use App\Models\ActivityLog;
use App\Models\AppSetting;
use Filament\Actions\Action;
use Filament\Forms;
use Filament\Forms\Concerns\InteractsWithForms;
use Filament\Forms\Contracts\HasForms;
use Filament\Forms\Form;
use Filament\Notifications\Notification;
use Filament\Pages\Page;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Mail;

class ManageWhatsappSettings extends Page implements HasForms
{
    use InteractsWithForms;

    protected static ?string $navigationIcon = 'heroicon-o-chat-bubble-left-right';

    protected static ?string $navigationGroup = 'System';

    protected static ?string $navigationLabel = 'Upgrade, WA & Email Admin';

    protected static ?string $title = 'Pengaturan Upgrade Paket via WhatsApp & Email';

    protected static ?int $navigationSort = 5;

    protected static string $view = 'filament.pages.manage-whatsapp-settings';

    public ?array $data = [];

    public static function canAccess(): bool
    {
        return Auth::user()?->can('packages.manage') ?? false;
    }

    public function mount(): void
    {
        $this->form->fill([
            'admin_whatsapp_number' => AppSetting::getValue('admin_whatsapp_number', '6281200000001'),
            'admin_notification_email' => AppSetting::getValue('admin_notification_email', 'admin@ruangin.local'),
            'manual_payment_info' => AppSetting::getValue('manual_payment_info', 'Transfer BCA 1234567890 a.n. Ruangin Official — Kirim bukti transfer ke WhatsApp Admin untuk aktivasi instan.'),
            'upgrade_wa_template' => AppSetting::getValue(
                'upgrade_wa_template',
                'Halo Admin Ruangin, saya {name} ({email}) ingin upgrade paket ke *{package}* ({price}). Mohon info pembayarannya, terima kasih.'
            ),
        ]);
    }

    public function form(Form $form): Form
    {
        return $form
            ->schema([
                Forms\Components\Section::make('Kontak WhatsApp, Email Notifikasi & Instruksi Pembayaran')
                    ->description('Digunakan oleh aplikasi Mobile Ruangin dan sistem email otomatis saat user meminta upgrade paket.')
                    ->columns(2)
                    ->schema([
                        Forms\Components\TextInput::make('admin_whatsapp_number')
                            ->label('Nomor WhatsApp Admin (Penerima Request Upgrade)')
                            ->placeholder('Contoh: 6281234567890')
                            ->helperText('Gunakan awalan 62 atau 08. Sistem otomatis memformat ke tautan wa.me.')
                            ->required()
                            ->maxLength(30),

                        Forms\Components\TextInput::make('admin_notification_email')
                            ->label('Email Admin Penerima Notifikasi Request Upgrade')
                            ->email()
                            ->placeholder('Contoh: admin@ruangin.local')
                            ->helperText('Driver email aktif saat ini: ' . config('mail.default') . ' (atur SMTP Gmail/Brevo gratis di .env).')
                            ->required()
                            ->maxLength(255),

                        Forms\Components\Textarea::make('manual_payment_info')
                            ->label('Instruksi Pembayaran Manual (Ditampilkan di Mobile App & Email)')
                            ->rows(3)
                            ->columnSpanFull()
                            ->required(),

                        Forms\Components\Textarea::make('upgrade_wa_template')
                            ->label('Template Pesan WhatsApp Otomatis')
                            ->rows(3)
                            ->columnSpanFull()
                            ->helperText('Variabel yang bisa dipakai: {name}, {email}, {package}, {code}, {price}')
                            ->required(),
                    ]),
            ])
            ->statePath('data');
    }

    protected function getHeaderActions(): array
    {
        return [
            Action::make('sendTestMail')
                ->label('Kirim Email Tes')
                ->icon('heroicon-o-paper-airplane')
                ->color('info')
                ->action(function (): void {
                    $target = AppSetting::getValue('admin_notification_email', Auth::user()?->email);
                    try {
                        Mail::to($target)->send(new WelcomeRegisteredMail(Auth::user()));

                        Notification::make()
                            ->title("Email tes berhasil dikirim ke {$target}")
                            ->body('Driver aktif: ' . config('mail.default') . (config('mail.default') === 'log' ? ' (cek storage/logs/laravel.log).' : '.'))
                            ->success()
                            ->send();
                    } catch (\Throwable $e) {
                        Notification::make()
                            ->title('Gagal mengirim email tes')
                            ->body($e->getMessage())
                            ->danger()
                            ->send();
                    }
                }),
        ];
    }

    protected function getFormActions(): array
    {
        return [
            Action::make('save')
                ->label('Simpan Pengaturan')
                ->submit('save'),
        ];
    }

    public function save(): void
    {
        $state = $this->form->getState();

        foreach ($state as $key => $value) {
            AppSetting::setValue($key, (string) $value);
        }

        ActivityLog::record(
            action: 'settings.whatsapp_updated',
            description: 'Memperbarui nomor WhatsApp Admin, email notifikasi & instruksi pembayaran manual.',
        );

        Notification::make()
            ->title('Pengaturan WhatsApp & Email berhasil disimpan!')
            ->success()
            ->send();
    }
}

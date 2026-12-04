<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Mail\WelcomeRegisteredMail;
use App\Models\AppSetting;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Mail;
use Inertia\Inertia;
use Inertia\Response;

/** The four AppSetting rows used by upgrade requests: admin WA, notification email, payment info, WA template. */
class WhatsappSettingController extends Controller
{
    private const DEFAULTS = [
        'admin_whatsapp_number' => '6281200000001',
        'admin_notification_email' => 'admin@ruangin.local',
        'manual_payment_info' => 'Transfer BCA 1234567890 a.n. Ruangin Official — Kirim bukti transfer ke WhatsApp Admin untuk aktivasi instan.',
        'upgrade_wa_template' => 'Halo Admin Ruangin, saya {name} ({email}) ingin upgrade paket ke *{package}* ({price}). Mohon info pembayarannya, terima kasih.',
    ];

    public function index(): Response
    {
        return Inertia::render('Admin/WhatsappSetting/Index', [
            'breadcrumbs' => $this->crumbs(['System' => route('admin.whatsapp-settings.index'), 'WhatsApp & Email' => route('admin.whatsapp-settings.index')]),
            'settings' => collect(self::DEFAULTS)->map(fn ($default, $key) => AppSetting::getValue($key, $default)),
            'mailDriver' => config('mail.default'),
        ]);
    }

    public function update(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'admin_whatsapp_number' => ['required', 'string', 'max:30'],
            'admin_notification_email' => ['required', 'email', 'max:255'],
            'manual_payment_info' => ['required', 'string'],
            'upgrade_wa_template' => ['required', 'string'],
        ]);

        foreach ($data as $key => $value) {
            AppSetting::setValue($key, (string) $value);
        }

        log_activity('Memperbarui nomor WhatsApp Admin, email notifikasi & instruksi pembayaran manual.', action: 'settings.whatsapp_updated');

        return $this->done('admin.whatsapp-settings.index', 'Pengaturan WhatsApp & Email berhasil disimpan.');
    }

    public function testEmail(Request $request): RedirectResponse
    {
        $target = AppSetting::getValue('admin_notification_email', $request->user()->email);

        try {
            Mail::to($target)->send(new WelcomeRegisteredMail($request->user()));
        } catch (\Throwable $e) {
            return $this->failed("Gagal mengirim email tes: {$e->getMessage()}");
        }

        $hint = config('mail.default') === 'log' ? ' (driver log: cek storage/logs/laravel.log)' : '';

        return back()->with('alertState', 'success')->with('alertMessage', "Email tes berhasil dikirim ke {$target}{$hint}.");
    }
}

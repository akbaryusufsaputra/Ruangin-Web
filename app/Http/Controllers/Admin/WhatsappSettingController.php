<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Mail\WelcomeRegisteredMail;
use App\Models\AppSetting;
use App\Models\TrialClaim;
use App\Services\FounderSlots;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Mail;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Support WhatsApp number (shown in the app), the admin notification email (internal), the public
 * support email (privacy and account-deletion pages) and the Lifetime Founder quota.
 */
class WhatsappSettingController extends Controller
{
    private const DEFAULTS = [
        'admin_whatsapp_number' => AppSetting::DEFAULT_SUPPORT_WHATSAPP,
        'admin_notification_email' => 'admin@sketyuk.local',
        'support_email' => '',
        'founder_quota' => FounderSlots::DEFAULT_QUOTA,
    ];

    public function index(): Response
    {
        return Inertia::render('Admin/WhatsappSetting/Index', [
            'breadcrumbs' => $this->crumbs(['System' => route('admin.whatsapp-settings.index'), 'WhatsApp & Email' => route('admin.whatsapp-settings.index')]),
            'settings' => collect(self::DEFAULTS)->map(fn ($default, $key) => AppSetting::getValue($key, (string) $default)),
            'mailDriver' => config('mail.default'),
            'founder' => FounderSlots::status() + ['trials_granted' => TrialClaim::count()],
        ]);
    }

    public function update(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'admin_whatsapp_number' => ['required', 'string', 'max:30'],
            'admin_notification_email' => ['required', 'email', 'max:255'],
            'support_email' => ['nullable', 'email', 'max:255'],
            'founder_quota' => ['required', 'integer', 'min:0', 'max:100000'],
        ]);

        foreach ($data as $key => $value) {
            AppSetting::setValue($key, (string) $value);
        }

        log_activity("Memperbarui nomor WhatsApp support, email notifikasi admin, email support & kuota Founder ({$data['founder_quota']}).", action: 'settings.whatsapp_updated');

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

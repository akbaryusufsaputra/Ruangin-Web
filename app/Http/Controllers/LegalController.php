<?php

namespace App\Http\Controllers;

use App\Models\AppSetting;
use App\Models\User;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Hash;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Public pages Google Play asks for: the privacy policy and a web route to delete an
 * account without the app. Contact details come from the admin settings: the support email
 * and the in-app private ticket. WhatsApp support is for Lifetime Founder only, so it is not shown here.
 */
class LegalController extends Controller
{
    public function privacy(): Response
    {
        return Inertia::render('Legal/Privacy', $this->contact());
    }

    public function terms(): Response
    {
        return Inertia::render('Legal/Terms', $this->contact());
    }

    /** Where app users land after resetting their password (FortifyServiceProvider); they sign in from the app, not here. */
    public function passwordChanged(): Response
    {
        return Inertia::render('Admin/Auth/PasswordChanged', $this->contact());
    }

    public function deleteAccountPage(Request $request): Response
    {
        return Inertia::render('Legal/DeleteAccount', [
            ...$this->contact(),
            'deleted' => (bool) $request->session()->get('account_deleted', false),
        ]);
    }

    public function deleteAccount(Request $request): RedirectResponse
    {
        $validated = $request->validate([
            'email' => ['required', 'email'],
            'password' => ['required', 'string'],
            'confirm' => ['accepted'],
        ], [
            'confirm.accepted' => 'Centang konfirmasi bahwa akun dan datanya akan dihapus.',
        ]);

        $user = User::where('email', strtolower(trim($validated['email'])))->first();

        if (! $user || ! Hash::check($validated['password'], $user->password)) {
            throw ValidationException::withMessages([
                'email' => 'Email atau password tidak sesuai.',
            ]);
        }

        $user->deleteAccount('web');

        return redirect()->route('account-deletion')->with('account_deleted', true);
    }

    /** @return array{appName: string, contactEmail: ?string, playStoreUrl: string} */
    private function contact(): array
    {
        return [
            'appName' => 'SketYuk!',
            'contactEmail' => AppSetting::getValue('support_email') ?: null,
            'playStoreUrl' => AppSetting::playStoreUrl(),
        ];
    }
}

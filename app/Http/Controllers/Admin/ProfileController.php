<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Hash;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Rules\Password;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;

class ProfileController extends Controller
{
    public function show(): Response
    {
        return Inertia::render('Admin/Profile/Show', [
            'breadcrumbs' => $this->crumbs(['Profil' => route('admin.profile.show')]),
        ]);
    }

    public function update(Request $request): RedirectResponse
    {
        $user = $request->user();
        $data = $request->validate([
            'name' => ['required', 'string', 'max:255'],
            'email' => ['required', 'email', 'max:255', Rule::unique('users')->ignore($user->id)],
            'phone' => ['nullable', 'string', 'max:30'],
        ]);

        $user->update($data);
        log_activity("Update profil {$user->name}", $user, action: 'profile.updated');

        return $this->done('admin.profile.show', 'Profil berhasil diperbarui.');
    }

    public function showPassword(): Response
    {
        return Inertia::render('Admin/Profile/Password', [
            'breadcrumbs' => $this->crumbs(['Profil' => route('admin.profile.show'), 'Password' => route('admin.profile.password')]),
        ]);
    }

    public function updatePassword(Request $request): RedirectResponse
    {
        // Field names follow med-expo's Profile/Password.vue.
        $request->validate([
            'password_saat_ini' => ['required', 'string'],
            'password' => ['required', 'string', Password::min(8), 'confirmed'],
        ]);

        $user = $request->user();

        if (! Hash::check($request->password_saat_ini, $user->password)) {
            throw ValidationException::withMessages(['password_saat_ini' => 'Password saat ini tidak sesuai.']);
        }

        $user->update(['password' => $request->password]);
        log_activity("{$user->name} mengganti password", $user, action: 'profile.password_changed');

        return $this->done('admin.profile.password', 'Password berhasil diganti.');
    }
}

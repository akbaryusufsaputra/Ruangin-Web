<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Mail\WelcomeRegisteredMail;
use App\Models\ActivityLog;
use App\Models\Package;
use App\Models\Role;
use App\Models\User;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Mail;
use Illuminate\Validation\ValidationException;

class AuthController extends Controller
{
    public function register(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'name' => ['required', 'string', 'max:255'],
            'email' => ['required', 'string', 'email', 'max:255', 'unique:users,email'],
            'phone' => ['nullable', 'string', 'max:30'],
            'password' => ['required', 'string', 'min:8'],
            'device_name' => ['nullable', 'string', 'max:100'],
        ]);

        $freePackage = Package::query()->where('code', 'free')->first();

        $user = User::create([
            'name' => $validated['name'],
            'email' => strtolower(trim($validated['email'])),
            'phone' => $validated['phone'] ?? null,
            'user_type' => 'mobile',
            'is_active' => true,
            'package_id' => $freePackage?->id,
            'package_started_at' => now(),
            'password' => $validated['password'],
        ]);

        if ($staffRoleId = Role::where('slug', 'staff')->value('id')) {
            $user->roles()->attach($staffRoleId);
        }
        $user->forceFill(['last_login_at' => now()])->saveQuietly();

        ActivityLog::record(
            action: 'auth.register_mobile',
            description: "User mobile baru mendaftar: {$user->name} ({$user->email}).",
            actor: $user,
            subject: $user,
        );

        try {
            Mail::to($user->email)->send(new WelcomeRegisteredMail($user));
        } catch (\Throwable $e) {
            Log::warning("Gagal mengirim email selamat datang mobile ke {$user->email}: {$e->getMessage()}");
        }

        $token = $user->createToken($validated['device_name'] ?? 'ruangin-mobile')->plainTextToken;

        return response()->json([
            'message' => 'Pendaftaran berhasil.',
            'token' => $token,
            'token_type' => 'Bearer',
            'user' => $this->formatUserPayload($user->fresh('package')),
        ], 201);
    }

    public function login(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'email' => ['required', 'email'],
            'password' => ['required', 'string'],
            'device_name' => ['nullable', 'string', 'max:100'],
        ]);

        $user = User::with('package')
            ->where('email', strtolower(trim($validated['email'])))
            ->first();

        if (! $user || ! Hash::check($validated['password'], $user->password)) {
            throw ValidationException::withMessages([
                'email' => ['Email atau password tidak sesuai.'],
            ]);
        }

        if (! $user->is_active) {
            return response()->json([
                'message' => 'Akun Anda sedang dinonaktifkan oleh Admin. Hubungi Admin via WhatsApp.',
            ], 403);
        }

        $user->forceFill(['last_login_at' => now()])->saveQuietly();

        ActivityLog::record(
            action: 'auth.login_mobile',
            description: "{$user->name} login melalui aplikasi Mobile.",
            actor: $user,
            subject: $user,
        );

        $token = $user->createToken($validated['device_name'] ?? 'ruangin-mobile')->plainTextToken;

        return response()->json([
            'message' => 'Login berhasil.',
            'token' => $token,
            'token_type' => 'Bearer',
            'user' => $this->formatUserPayload($user),
        ]);
    }

    public function me(Request $request): JsonResponse
    {
        /** @var User $user */
        $user = $request->user()->fresh('package');

        return response()->json([
            'user' => $this->formatUserPayload($user),
            'server_time' => now()->toIso8601String(),
        ]);
    }

    public function logout(Request $request): JsonResponse
    {
        $request->user()?->currentAccessToken()?->delete();

        return response()->json([
            'message' => 'Logout berhasil.',
        ]);
    }

    public static function formatUserPayload(User $user): array
    {
        $effectivePkg = $user->effectivePackage();
        $isExpired = $user->hasExpiredPackage();
        $isPro = $user->isProActive();

        return [
            'id' => $user->id,
            'name' => $user->name,
            'email' => $user->email,
            'phone' => $user->phone,
            'user_type' => $user->user_type,
            'is_active' => (bool) $user->is_active,
            // Pass to BillingFlowParams.setObfuscatedAccountId() so the purchase is bound to this account.
            'play_obfuscated_account_id' => $user->playAccountId(),
            // Same role names as before the med-expo switch (super_admin, staff, ...).
            'roles' => $user->roles->map(fn ($role) => str_replace('-', '_', $role->slug))->values()->all(),
            'permissions' => $user->roles->flatMap(fn ($role) => $role->permissions ?? [])->unique()->values()->all(),
            'entitlement' => [
                'is_pro' => $isPro,
                'package_code' => $effectivePkg?->code ?? 'free',
                'product_type' => $effectivePkg?->product_type ?? 'free',
                'package_name' => $effectivePkg?->name ?? 'Sketyuk Gratis (Free)',
                'is_lifetime' => $isPro && ($user->package_expires_at === null),
                'started_at' => $user->package_started_at?->toIso8601String(),
                'expires_at' => $isPro ? $user->package_expires_at?->toIso8601String() : null,
                'is_expired' => $isExpired,
                'unlocked_features' => $user->unlockedFeatureCodes(),
                'limits' => [
                    'max_projects' => $effectivePkg?->max_projects,
                    'max_rooms_per_project' => $effectivePkg?->max_rooms_per_project,
                    'max_floors_per_project' => $effectivePkg?->max_floors_per_project,
                    'max_wa_shares_per_day' => $effectivePkg?->max_wa_shares_per_day,
                ],
            ],
        ];
    }
}

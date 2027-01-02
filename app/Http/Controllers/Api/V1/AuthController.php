<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Mail\WelcomeRegisteredMail;
use App\Models\ActivityLog;
use App\Models\Package;
use App\Models\Role;
use App\Models\TrialClaim;
use App\Models\User;
use App\Models\UserDevice;
use App\Services\GoogleIdTokenVerifier;
use App\Services\Referral\ReferralRejected;
use App\Services\Referral\Referrals;
use App\Services\Security\EntitlementSigner;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Laravel\Sanctum\PersonalAccessToken;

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
            // Android ID; the sign-up trial needs it (one per device).
            'device_id' => ['nullable', 'string', 'max:128'],
        ]);

        if ($closed = $this->mobileSignupClosedResponse()) {
            return $closed;
        }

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

        $trialGranted = $this->grantSignupTrial($user, null, $validated['device_id'] ?? null);

        $token = $this->issueToken($user, $validated['device_name'] ?? null);

        return response()->json([
            'message' => 'Pendaftaran berhasil.',
            'token' => $token,
            'token_type' => 'Bearer',
            'trial_granted' => $trialGranted,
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

        if (! $user->canUseMobileApp()) {
            return $this->mobileLoginNotAllowedResponse();
        }

        $user->forceFill(['last_login_at' => now()])->saveQuietly();

        ActivityLog::record(
            action: 'auth.login_mobile',
            description: "{$user->name} login melalui aplikasi Mobile.",
            actor: $user,
            subject: $user,
        );

        $token = $this->issueToken($user, $validated['device_name'] ?? null);

        return response()->json([
            'message' => 'Login berhasil.',
            'token' => $token,
            'token_type' => 'Bearer',
            'user' => $this->formatUserPayload($user),
        ]);
    }

    /**
     * "Masuk dengan Google": verifies the app's Google ID token, then logs the
     * user in, links an existing email account, or registers a new one.
     * Spec: SketYuk! app repo, docs/api/google_auth_api.md.
     */
    public function google(
        Request $request,
        GoogleIdTokenVerifier $verifier,
        bool $existingOnly = false,
    ): JsonResponse
    {
        $validated = $request->validate([
            'id_token' => ['required', 'string', 'max:4096'],
            'device_name' => ['nullable', 'string', 'max:100'],
            // Android ID; limits the sign-up trial to one per device.
            'device_id' => ['nullable', 'string', 'max:128'],
            // "Punya kode?": only for a new account (see App\Services\Referral\Referrals).
            'referral_code' => ['nullable', 'string', 'max:40'],
        ]);
        $typedCode = $existingOnly ? '' : trim((string) ($validated['referral_code'] ?? ''));

        $claims = $verifier->verify($validated['id_token']);
        if ($claims === null) {
            return response()->json([
                'message' => 'Login Google tidak valid. Coba lagi.',
            ], 401);
        }

        // Trashed users are included so a deleted account is refused instead
        // of hitting the unique email index on create.
        $user = User::withTrashed()->with('package')->where('google_id', $claims['sub'])->first()
            ?? User::withTrashed()->with('package')->where('email', $claims['email'])->first();

        if ($user?->trashed()) {
            return response()->json([
                'message' => 'Akun ini sudah dihapus. Hubungi Admin via WhatsApp.',
            ], 403);
        }

        $isNewUser = false;
        $passwordReset = false;
        $trialGranted = false;
        if ($user === null) {
            if ($existingOnly) {
                return response()->json([
                    'message' => 'Akun ini belum terdaftar. Daftar dulu lewat aplikasi SketYuk! di HP.',
                ], 403);
            }
            if ($closed = $this->mobileSignupClosedResponse()) {
                return $closed;
            }
            try {
                [$user, $trialGranted] = $typedCode === ''
                    ? $this->signUpWithGoogle($claims, $request)
                    : $this->signUpWithCode($typedCode, $claims, $request);
            } catch (ReferralRejected $e) {
                return $e->toResponse();
            }
            $isNewUser = true;
            $this->sendWelcome($user);
        } else {
            if (! $user->is_active) {
                return response()->json([
                    'message' => 'Akun Anda sedang dinonaktifkan oleh Admin. Hubungi Admin via WhatsApp.',
                ], 403);
            }
            if (! $user->canUseMobileApp()) {
                return $this->mobileLoginNotAllowedResponse();
            }
            // Link an email/password account to Google on its first Google login.
            // Safe: Google verified that this person owns the email. Whoever signed up with it
            // did not have to prove that, so an unproven password and its logins end here.
            $passwordReset = $user->user_type === 'mobile' && $user->email_verified_at === null;
            if ($passwordReset) {
                $user->revokeUnprovenAccess();
            }
            $user->forceFill([
                'google_id' => $claims['sub'],
                'email_verified_at' => $user->email_verified_at ?? now(),
                'last_login_at' => now(),
            ])->saveQuietly();

            ActivityLog::record(
                action: 'auth.login_mobile_google',
                description: "{$user->name} login dengan Google melalui aplikasi Mobile.",
                actor: $user,
                subject: $user,
                properties: $passwordReset ? ['password_reset' => true] : [],
            );
        }

        if (Referrals::enabled()) {
            UserDevice::remember($user, $request);
        }

        $token = $this->issueToken($user, $validated['device_name'] ?? null);

        return response()->json([
            'message' => match (true) {
                $isNewUser => 'Akun baru dibuat dengan Google.',
                $passwordReset => 'Login dengan Google berhasil. Demi keamanan, password lama tidak berlaku lagi. Buat yang baru lewat Lupa Password.',
                default => 'Login dengan Google berhasil.',
            },
            'token' => $token,
            'token_type' => 'Bearer',
            'is_new_user' => $isNewUser,
            'trial_granted' => $trialGranted,
            'trial_days' => ! $trialGranted ? 0 : ($typedCode === '' ? TrialClaim::DAYS : Referrals::FRIEND_DAYS),
            ...(! $isNewUser && $typedCode !== '' ? ['referral_message' => 'Kode undangan hanya untuk pendaftar baru.'] : []),
            'user' => $this->formatUserPayload($user->fresh('package')),
        ]);
    }

    /** @return array{User, bool} the new account and whether it got the 2-day trial */
    private function signUpWithGoogle(array $claims, Request $request): array
    {
        $user = $this->registerFromGoogle($claims);

        return [$user, $this->grantSignupTrial($user, $claims['sub'], $request->input('device_id'))];
    }

    /**
     * Account, invitation and the 7 days are written together or not at all.
     *
     * @return array{User, bool}
     */
    private function signUpWithCode(string $typedCode, array $claims, Request $request): array
    {
        $referrals = app(Referrals::class);
        $code = $referrals->check($typedCode, $claims['sub'], $request);

        try {
            $user = DB::transaction(function () use ($referrals, $code, $claims, $request): User {
                $code = $referrals->takeSeat($code); // first: see takeSeat()
                $user = $this->registerFromGoogle($claims);
                $referrals->attach($code, $user, $claims['sub'], $request);
                if (! $this->grantSignupTrial($user, $claims['sub'], $request->input('device_id'), Referrals::FRIEND_DAYS)) {
                    throw new ReferralRejected('referral_device_used');
                }

                return $user;
            }, attempts: 3);
        } catch (UniqueConstraintViolationException) {
            throw new ReferralRejected('referral_device_used'); // the same account signed up twice at once
        }

        return [$user, true];
    }

    private function sendWelcome(User $user): void
    {
        try {
            Mail::to($user->email)->send(new WelcomeRegisteredMail($user));
        } catch (\Throwable $e) {
            Log::warning("Gagal mengirim email selamat datang mobile ke {$user->email}: {$e->getMessage()}");
        }
    }

    /** Google sign-in for the web drawing page: unknown emails are refused. */
    public function googleExisting(Request $request, GoogleIdTokenVerifier $verifier): JsonResponse
    {
        return $this->google($request, $verifier, existingOnly: true);
    }

    /** Mobile Sanctum token that expires (sliding: renewed by /auth/me). */
    private function issueToken(User $user, ?string $deviceName): string
    {
        return $user->createToken(
            $deviceName ?: 'sketyuk-mobile',
            ['*'],
            now()->addDays((int) config('security.tokens.ttl_days', 60)),
        )->plainTextToken;
    }

    private function mobileLoginNotAllowedResponse(): JsonResponse
    {
        return response()->json([
            'message' => 'Akun ini tidak diizinkan masuk lewat aplikasi Mobile. Gunakan panel web atau hubungi Admin.',
        ], 403);
    }

    /** New app sign-ups get the "staff" role; refuse them up front when that role may not use the app. */
    private function mobileSignupClosedResponse(): ?JsonResponse
    {
        $staff = Role::where('slug', 'staff')->first();
        if ($staff === null || $staff->allow_mobile_login) {
            return null;
        }

        return response()->json([
            'message' => 'Pendaftaran lewat aplikasi Mobile sedang ditutup. Hubungi Admin via WhatsApp.',
        ], 403);
    }

    /** @param array{sub: string, email: string, name: ?string} $claims */
    private function registerFromGoogle(array $claims): User
    {
        $freePackage = Package::query()->where('code', 'free')->first();
        $name = $claims['name'] ?: Str::before($claims['email'], '@');

        $user = User::create([
            'name' => $name,
            'email' => $claims['email'],
            'google_id' => $claims['sub'],
            'user_type' => 'mobile',
            'is_active' => true,
            'package_id' => $freePackage?->id,
            'package_started_at' => now(),
            // No password chosen: a random one, so password login stays closed
            // until the user sets one (e.g. via "lupa password").
            'password' => Str::random(48),
        ]);
        $user->forceFill([
            'email_verified_at' => now(),
            'last_login_at' => now(),
        ])->saveQuietly();

        if ($staffRoleId = Role::where('slug', 'staff')->value('id')) {
            $user->roles()->attach($staffRoleId);
        }

        ActivityLog::record(
            action: 'auth.register_mobile_google',
            description: "User mobile baru mendaftar dengan Google: {$user->name} ({$user->email}).",
            actor: $user,
            subject: $user,
        );

        return $user;
    }

    /**
     * New sign-ups get Pro Pass 2 Hari for free, once per device, and for Google also once per
     * Google account. An email sign-up must send device_id: without it there is no limit on
     * throwaway accounts, so it gets no trial. The claim is kept after the account is deleted
     * (see TrialClaim).
     */
    private function grantSignupTrial(User $user, ?string $googleSub, ?string $deviceId, int $days = TrialClaim::DAYS): bool
    {
        $trial = Package::query()->where('code', TrialClaim::PACKAGE_CODE)->first();
        $deviceId = filled($deviceId) ? strtolower(trim($deviceId)) : null;
        if ($trial === null || ($googleSub === null && $deviceId === null) || TrialClaim::alreadyClaimed($googleSub, $deviceId)) {
            return false;
        }

        try {
            DB::transaction(function () use ($user, $trial, $googleSub, $deviceId, $days): void {
                TrialClaim::create([
                    'google_sub' => $googleSub,
                    'device_id' => $deviceId,
                    'user_id' => $user->id,
                    'claimed_at' => now(),
                ]);
                $user->assignPackageManually(
                    newPackage: $trial,
                    admin: $user,
                    amountPaidIdr: 0,
                    paymentMethod: $googleSub === null ? 'trial_email' : 'trial_google',
                    notes: "Pro gratis {$days} hari (daftar dengan ".($googleSub === null ? 'email' : 'Google').($days === TrialClaim::DAYS ? '' : ' dan kode undangan').')',
                    customExpiresAt: now()->addDays($days),
                    sendMail: false,
                );
            });
        } catch (UniqueConstraintViolationException) {
            return false; // the same Google account signed up twice at once
        }

        return true;
    }

    public function me(Request $request): JsonResponse
    {
        /** @var User $user */
        $user = $request->user()->fresh('package');

        // Sliding expiry: a phone that keeps checking in stays signed in.
        $token = $request->user()->currentAccessToken();
        if ($token instanceof PersonalAccessToken && $token->expires_at !== null) {
            $token->forceFill(['expires_at' => now()->addDays((int) config('security.tokens.ttl_days', 60))])->save();
        }

        return response()->json([
            'user' => $this->formatUserPayload($user),
            'server_time' => now()->toIso8601String(),
        ]);
    }

    public function updateProfile(Request $request): JsonResponse
    {
        // Older app builds send the profession as "role".
        if (! $request->has('profession') && $request->has('role')) {
            $request->merge(['profession' => $request->input('role')]);
        }

        // Email stays read-only: it is the login and Google-link key.
        $validated = $request->validate([
            'name' => ['sometimes', 'required', 'string', 'max:255'],
            'phone' => ['sometimes', 'nullable', 'string', 'max:30'],
            'address' => ['sometimes', 'nullable', 'string', 'max:500'],
            'profession' => ['sometimes', 'nullable', 'string', 'max:100'],
            'business_name' => ['sometimes', 'nullable', 'string', 'max:255'],
        ]);

        /** @var User $user */
        $user = $request->user();
        $user->update($validated);

        ActivityLog::record(
            action: 'auth.update_profile_mobile',
            description: "{$user->name} memperbarui profil melalui aplikasi Mobile.",
            actor: $user,
            subject: $user,
            properties: ['fields' => array_keys($validated)],
        );

        return response()->json([
            'message' => 'Profil berhasil diperbarui.',
            'user' => $this->formatUserPayload($user->fresh('package')),
        ]);
    }

    /**
     * Play-required self-service deletion. Confirmed with the account password, or for a
     * Google account with a fresh Google ID token for the same Google user.
     */
    public function deleteAccount(Request $request, GoogleIdTokenVerifier $verifier): JsonResponse
    {
        $validated = $request->validate([
            'password' => ['nullable', 'string', 'required_without:id_token'],
            'id_token' => ['nullable', 'string', 'max:4096'],
        ]);

        /** @var User $user */
        $user = $request->user();

        $confirmed = (! empty($validated['password']) && Hash::check($validated['password'], $user->password))
            || (! empty($validated['id_token']) && $user->google_id !== null
                && ($verifier->verify($validated['id_token'])['sub'] ?? null) === $user->google_id);

        if (! $confirmed) {
            throw ValidationException::withMessages([
                'password' => ['Konfirmasi tidak cocok. Akun tidak dihapus.'],
            ]);
        }

        $user->deleteAccount('mobile');

        return response()->json([
            'message' => 'Akun berhasil dihapus.',
        ]);
    }

    public function logout(Request $request): JsonResponse
    {
        $request->user()?->currentAccessToken()?->delete();

        return response()->json([
            'message' => 'Logout berhasil.',
        ]);
    }

    /**
     * `entitlement_token` is the Ed25519-signed copy of `entitlement`; the app trusts
     * Pro status only through it (see App\Services\Security\EntitlementSigner).
     */
    public static function formatUserPayload(User $user): array
    {
        $effectivePkg = $user->effectivePackage();
        $isExpired = $user->hasExpiredPackage();
        $isPro = $user->isProActive();

        $entitlement = [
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
        ];

        return [
            'id' => $user->id,
            'name' => $user->name,
            'email' => $user->email,
            'phone' => $user->phone,
            'address' => $user->address,
            'profession' => $user->profession,
            'business_name' => $user->business_name,
            'user_type' => $user->user_type,
            'is_active' => (bool) $user->is_active,
            // Pass to BillingFlowParams.setObfuscatedAccountId() so the purchase is bound to this account.
            'play_obfuscated_account_id' => $user->playAccountId(),
            // Same role names as before the med-expo switch (super_admin, staff, ...).
            'roles' => $user->roles->map(fn ($role) => str_replace('-', '_', $role->slug))->values()->all(),
            'permissions' => $user->roles->flatMap(fn ($role) => $role->permissions ?? [])->unique()->values()->all(),
            'entitlement' => $entitlement,
            'entitlement_token' => app(EntitlementSigner::class)->sign($user, $entitlement),
        ];
    }
}

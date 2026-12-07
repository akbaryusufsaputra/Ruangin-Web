<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Mail\WelcomeRegisteredMail;
use App\Models\Package;
use App\Models\Role;
use App\Models\Transaction;
use App\Models\User;
use Carbon\Carbon;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Mail;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Admin users (user_type = admin). MobileUserController reuses everything with
 * user_type = mobile and no panel roles.
 */
class UserController extends Controller
{
    protected string $userType = 'admin';

    protected string $prefix = 'users';

    protected string $title = 'User Admin & Operator';

    protected bool $withRoles = true;

    protected function breadcrumbs(array $extra = []): array
    {
        return $this->crumbs([($this->withRoles ? 'System' : 'User & Device') => route("admin.{$this->prefix}.index"), $this->title => route("admin.{$this->prefix}.index")] + $extra);
    }

    protected function query(): Builder
    {
        return User::query()->where('user_type', $this->userType);
    }

    /** Route-bound users must belong to this screen's user type. */
    protected function guardType(User $user): void
    {
        abort_unless($user->user_type === $this->userType, 404);
    }

    public function index(): Response
    {
        return Inertia::render('Admin/User/Index', [
            'breadcrumbs' => $this->breadcrumbs(),
            'kind' => $this->kind(),
            'packages' => $this->packageOptions(),
        ]);
    }

    public function table(Request $request): JsonResponse
    {
        // package.code lets the list mark Lifetime Founder owners; the package filter finds them.
        $query = $this->query()->with(['package:id,code,name,is_pro', 'roles:id,name,slug'])->latest();

        if (! $this->withRoles) {
            $query->withCount('projects');
        }

        return $this->datatable($query, $request);
    }

    public function create(): Response
    {
        return $this->form();
    }

    public function edit(User $user): Response
    {
        $this->guardType($user);

        return $this->form($user->load('roles:id'));
    }

    protected function form(?User $user = null): Response
    {
        return Inertia::render('Admin/User/Form', [
            'breadcrumbs' => $this->breadcrumbs([$user ? 'Edit' : 'Tambah' => $user ? route("admin.{$this->prefix}.edit", $user) : route("admin.{$this->prefix}.create")]),
            'kind' => $this->kind(),
            'user' => $user,
            'packages' => $this->packageOptions(),
            'roles' => $this->withRoles ? $this->assignableRoles()->map->only(['id', 'name'])->values() : [],
            'defaultPackageId' => Package::where('code', 'free')->value('id'),
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $data = $this->validated($request);

        $user = DB::transaction(function () use ($data) {
            $user = User::create([...collect($data)->except('roles')->all(), 'user_type' => $this->userType]);
            $this->syncRoles($user, $data['roles'] ?? null);

            return $user;
        });

        log_activity("Tambah user {$user->name} ({$user->email})", $user, action: 'user.created');
        $this->sendWelcome($user, $data['password']);

        return $this->done("admin.{$this->prefix}.index", 'User berhasil ditambahkan.');
    }

    public function update(Request $request, User $user): RedirectResponse
    {
        $this->guardType($user);
        $this->guardSuperAdmin($request, $user);

        $data = $this->validated($request, $user);

        if (blank($data['password'] ?? null)) {
            unset($data['password']);
        }
        if ($user->is($request->user())) {
            unset($data['is_active']); // cannot lock yourself out
        }

        DB::transaction(function () use ($user, $data) {
            $user->update(collect($data)->except('roles')->all());
            $this->syncRoles($user, $data['roles'] ?? null);
        });

        log_activity("Edit user {$user->name} ({$user->email})", $user, action: 'user.updated');

        return $this->done("admin.{$this->prefix}.index", 'User berhasil diperbarui.');
    }

    public function destroy(Request $request, User $user): RedirectResponse
    {
        $this->guardType($user);
        $this->guardSuperAdmin($request, $user);

        if ($user->is($request->user())) {
            return $this->failed('Anda tidak dapat menghapus akun sendiri.');
        }

        $user->delete();
        log_activity("Hapus user {$user->name} ({$user->email})", null, action: 'user.deleted');

        return $this->done("admin.{$this->prefix}.index", 'User berhasil dihapus.');
    }

    public function toggleActive(Request $request, User $user): RedirectResponse
    {
        $this->guardType($user);
        $this->guardSuperAdmin($request, $user);

        if ($user->is($request->user())) {
            return $this->failed('Anda tidak dapat menonaktifkan akun sendiri.');
        }

        // User::booted revokes tokens/sessions and logs when deactivated.
        $user->update(['is_active' => ! $user->is_active]);

        return back()->with('alertState', 'success')->with('alertMessage', $user->is_active ? 'Akun berhasil diaktifkan.' : 'Akun dinonaktifkan & seluruh sesi/token dicabut.');
    }

    public function assignPackage(Request $request, User $user): RedirectResponse
    {
        $this->guardType($user);

        $data = $request->validate([
            'package_id' => ['required', Rule::exists('packages', 'id')->where('is_active', true)],
            'payment_method' => ['required', Rule::in(['manual_wa', 'transfer_bank', 'promo_admin'])],
            'amount_paid_idr' => ['required', 'integer', 'min:0'],
            'custom_expires_at' => ['nullable', 'date'],
            'notes' => ['nullable', 'string', 'max:1000'],
        ]);

        $package = Package::findOrFail($data['package_id']);
        DB::transaction(function () use ($user, $package, $request, $data): void {
            $history = $user->assignPackageManually(
                newPackage: $package,
                admin: $request->user(),
                amountPaidIdr: (int) $data['amount_paid_idr'],
                paymentMethod: $data['payment_method'],
                notes: $data['notes'] ?? null,
                customExpiresAt: filled($data['custom_expires_at'] ?? null) ? Carbon::parse($data['custom_expires_at']) : null,
            );
            Transaction::recordManual($history, $package, $request->user());
        });

        return back()->with('alertState', 'success')->with('alertMessage', "Paket {$user->name} berhasil diubah ke {$package->name}.");
    }

    protected function validated(Request $request, ?User $user = null): array
    {
        $rules = [
            'name' => ['required', 'string', 'max:255'],
            'email' => ['required', 'email', 'max:255', Rule::unique('users')->ignore($user?->id)],
            'phone' => ['nullable', 'string', 'max:30'],
            'password' => [$user ? 'nullable' : 'required', 'string', 'min:8'],
            'package_id' => ['required', Rule::exists('packages', 'id')],
            'package_expires_at' => ['nullable', 'date'],
            'package_note' => ['nullable', 'string', 'max:255'],
            'is_active' => ['boolean'],
        ];

        if ($this->withRoles) {
            $rules['roles'] = ['required', 'array', 'min:1'];
            $rules['roles.*'] = [Rule::in($this->assignableRoles()->pluck('id'))];
        }

        return $request->validate($rules);
    }

    /** Panel roles this admin may hand out; only a super admin may grant super admin. */
    protected function assignableRoles()
    {
        return Role::whereIn('type', config('role.panel_types'))
            ->when(! auth()->user()->isSuperAdmin(), fn ($q) => $q->where('slug', '!=', config('role.super_admin_slug')))
            ->orderBy('name')->get();
    }

    protected function syncRoles(User $user, ?array $roleIds): void
    {
        if ($this->withRoles) {
            // Roles the editor cannot assign (super admin) are kept as they were.
            $kept = $user->roles()->whereNotIn('roles.id', $this->assignableRoles()->pluck('id'))->pluck('roles.id')->all();
            $user->roles()->sync([...$kept, ...($roleIds ?? [])]);
            if (! in_array($user->last_active_role_id, $user->roles()->pluck('roles.id')->all())) {
                $user->forceFill(['last_active_role_id' => null])->saveQuietly();
            }
        } elseif (! $user->roles()->exists() && ($staff = Role::where('slug', 'staff')->value('id'))) {
            $user->roles()->attach($staff);
        }
    }

    protected function guardSuperAdmin(Request $request, User $user): void
    {
        abort_if($user->isSuperAdmin() && ! $request->user()->isSuperAdmin(), 403);
    }

    protected function sendWelcome(User $user, ?string $plainPassword): void
    {
        try {
            Mail::to($user->email)->send(new WelcomeRegisteredMail($user, $plainPassword));
        } catch (\Throwable $e) {
            Log::warning("Gagal mengirim email selamat datang ke {$user->email}: {$e->getMessage()}");
        }
    }

    protected function kind(): array
    {
        return [
            'prefix' => $this->prefix,
            'permission' => "module.{$this->prefix}",
            'title' => $this->title,
            'withRoles' => $this->withRoles,
        ];
    }

    protected function packageOptions()
    {
        return Package::where('is_active', true)->orderBy('sort_order')->get()
            ->map(fn (Package $p) => [
                'value' => $p->id,
                'label' => "{$p->name} ({$p->formattedPrice()} · {$p->durationSummary()})",
                'price_idr' => $p->price_idr,
                'is_pro' => (bool) $p->is_pro,
                'duration_days' => $p->duration_days,
            ]);
    }
}

<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Role;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;

class RoleController extends Controller
{
    private function breadcrumbs(array $extra = []): array
    {
        return $this->crumbs(['System' => route('admin.roles.index'), 'Role' => route('admin.roles.index')] + $extra);
    }

    public function index(): Response
    {
        return Inertia::render('Admin/Role/Index', ['breadcrumbs' => $this->breadcrumbs()]);
    }

    public function table(Request $request): JsonResponse
    {
        return $this->datatable(Role::withCount('users')->orderBy('id'), $request);
    }

    public function create(): Response
    {
        return $this->form();
    }

    public function edit(Role $role): Response
    {
        return $this->form($role);
    }

    private function form(?Role $role = null): Response
    {
        return Inertia::render('Admin/Role/Form', [
            'breadcrumbs' => $this->breadcrumbs([$role ? 'Edit Role' : 'Tambah Role' => $role ? route('admin.roles.edit', $role) : route('admin.roles.create')]),
            'role' => $role,
            'userTypes' => config('role.user_types'),
            'userAccess' => collect(config('role.access_config'))->keys()->mapWithKeys(fn ($type) => [$type => user_access_tree($type)]),
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $role = Role::create($this->validated($request));
        log_activity("Tambah role {$role->name}", $role, action: 'role.created');

        return $this->done('admin.roles.index', 'Role berhasil ditambahkan.');
    }

    public function update(Request $request, Role $role): RedirectResponse
    {
        abort_if($role->isSuperAdmin() && ! $request->user()->isSuperAdmin(), 403);

        $data = $this->validated($request, $role);

        if ($role->isLocked()) {
            // Locked roles keep their identity; only permissions/description change.
            unset($data['name'], $data['type']);
        }

        $role->update($data);
        log_activity("Edit role {$role->name}", $role, action: 'role.updated');

        return $this->done('admin.roles.index', 'Role berhasil diperbarui.');
    }

    public function destroy(Role $role): RedirectResponse
    {
        if ($role->isLocked()) {
            return $this->failed('Role inti tidak dapat dihapus.');
        }

        if ($role->users()->exists()) {
            return $this->failed('Role masih dipakai oleh user. Pindahkan user ke role lain terlebih dahulu.');
        }

        $role->delete();
        log_activity("Hapus role {$role->name}", $role, action: 'role.deleted');

        return $this->done('admin.roles.index', 'Role berhasil dihapus.');
    }

    private function validated(Request $request, ?Role $role = null): array
    {
        $data = $request->validate([
            'name' => ['required', 'string', 'max:100'],
            'type' => ['required', Rule::in(collect(config('role.user_types'))->pluck('value'))],
            'description' => ['nullable', 'string', 'max:1000'],
            'allow_mobile_login' => ['boolean'],
            'permissions' => ['array'],
            // Fails closed: only values from the chosen type's catalogue.
            'permissions.*' => ['string', Rule::in(user_access_permissions($request->input('type')))],
        ]);

        $slug = Str::slug($data['name']);
        $taken = Role::withTrashed()->where('slug', $slug)->when($role, fn ($q) => $q->whereKeyNot($role->id))->exists();
        if ($taken && ! $role?->isLocked()) {
            throw \Illuminate\Validation\ValidationException::withMessages(['name' => 'Nama role sudah dipakai.']);
        }

        if (! $role?->isLocked()) {
            $data['slug'] = $slug;
        }
        $data['permissions'] = array_values($data['permissions'] ?? []);

        return $data;
    }
}

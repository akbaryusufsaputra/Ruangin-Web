<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

/** RoleSwitcher.vue: act as another role the user holds. */
class SwitchRoleController extends Controller
{
    public function store(Request $request): RedirectResponse
    {
        $request->validate(['role_id' => ['required', 'integer']]);

        $role = $request->user()->roles()
            ->whereIn('type', config('role.panel_types'))
            ->findOrFail($request->integer('role_id'));

        $request->user()->forceFill(['last_active_role_id' => $role->id])->save();

        return redirect()->to(home_for($request->user()))
            ->with('alertState', 'success')->with('alertMessage', "Sekarang bertindak sebagai {$role->name}.");
    }
}

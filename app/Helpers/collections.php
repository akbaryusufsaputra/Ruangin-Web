<?php

/*
 * Shared helpers, ported from med-expo's app/Helpers/collections.php.
 * Only the parts SketYuk! uses are kept; the per-audience branches
 * (participant, sponsor, faculty) are dropped because SketYuk! has one panel type.
 */

use App\Models\ActivityLog;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Route;

if (! function_exists('str_replace_multiple')) {
    function str_replace_multiple(array $search, $replace, $string)
    {
        foreach ($search as $term) {
            $string = str_replace($term, $replace, $string);
        }

        return $string;
    }
}

if (! function_exists('prepare_main_menu')) {
    /**
     * The sidebar from config/main-menu.php with `active`/`open` set for the current route.
     * Permission filtering happens client-side via hasAccess(), same as med-expo.
     */
    /** @param  ?string  $routeName  highlight this route's menu instead of the current one */
    function prepare_main_menu(?string $routeName = null)
    {
        $reserved = ['.index', '.create', '.edit', '.show', '.detail', '.table'];
        $routeName ??= Route::currentRouteName();
        $current = str_replace_multiple($reserved, '', (string) $routeName);
        $matches = fn (array $item) => in_array($routeName, $item['match'] ?? [], true)
            || str_replace_multiple($reserved, '', $item['route'] ?? '') === $current;

        return collect(config('main-menu.menu'))->map(function ($menu) use ($matches) {
            if ($menu['type'] !== 'menu') {
                return $menu;
            }

            if (empty($menu['children'])) {
                $menu['active'] = $matches($menu);

                return $menu;
            }

            $menu['children'] = collect($menu['children'])->map(function ($child) use ($matches) {
                $child['active'] = $child['open'] = $child['type'] === 'menu' && $matches($child);

                return $child;
            })->all();
            $menu['active'] = $menu['open'] = collect($menu['children'])->contains('active', true);

            return $menu;
        })->values();
    }
}

if (! function_exists('home_for')) {
    function home_for($user = null): string
    {
        return route('admin.dashboard.index');
    }
}

if (! function_exists('redirect_home_or_intended')) {
    function redirect_home_or_intended($user)
    {
        return redirect()->intended(home_for($user));
    }
}

if (! function_exists('forbidden_page_props')) {
    /**
     * @return array{message: string, ctaLabel: string, ctaUrl: string}
     */
    function forbidden_page_props($user, \Illuminate\Http\Request $request): array
    {
        return [
            'message' => 'Anda tidak memiliki izin untuk membuka halaman ini.',
            'ctaLabel' => 'Ke Dashboard',
            'ctaUrl' => home_for($user),
        ];
    }
}

if (! function_exists('user_access_tree')) {
    /**
     * The permission catalogue for one role type (config/role.php `access_config`).
     * Unknown types return [] so validation fails closed.
     */
    function user_access_tree(?string $type = null): array
    {
        $file = config("role.access_config.{$type}");

        return $file ? config("{$file}.access", []) : [];
    }
}

if (! function_exists('user_access_permissions')) {
    /**
     * Every permission value of a role type, flat. Without a type: all catalogues merged.
     */
    function user_access_permissions(?string $type = null): array
    {
        $trees = is_null($type)
            ? collect(config('role.access_config', []))->keys()->map(fn ($t) => user_access_tree($t))
            : collect([user_access_tree($type)]);

        return $trees
            ->flatMap(fn ($tree) => collect($tree)
                ->flatMap(fn ($module) => collect($module['sub_module'])
                    ->flatMap(fn ($sub) => collect($sub['activities'])->pluck('value'))))
            ->unique()
            ->values()
            ->all();
    }
}

if (! function_exists('response_json')) {
    function response_json($success = false, $error = null, $message = '', $data = null, array $misc = [])
    {
        return response()->json(collect([
            'success' => $success,
            'error' => $error,
            'message' => $message,
            'data' => $data,
        ])->merge($misc));
    }
}

if (! function_exists('format_money')) {
    function format_money($value = 0, $showZero = true)
    {
        if ($showZero) {
            return number_format((float) $value, 0, ',', '.');
        }

        return $value > 0 ? number_format((float) $value, 0, ',', '.') : null;
    }
}

if (! function_exists('log_activity')) {
    /**
     * med-expo's log_activity() signature, written to SketYuk!'s own activity_logs table.
     */
    function log_activity(string $description, ?Model $model = null, array $extra = [], $causer = null, ?string $action = null): ActivityLog
    {
        $action ??= $model ? strtolower(class_basename($model)).'.changed' : 'system';

        if ($model && $model->wasChanged()) {
            $extra = ['old' => array_intersect_key($model->getOriginal(), $model->getChanges()), 'new' => $model->getChanges()] + $extra;
        }

        return ActivityLog::record(
            action: $action,
            description: $description,
            actor: $causer ?? Auth::user(),
            subject: $model,
            properties: $extra,
        );
    }
}
